<?php
/**
 * Catalog Controller for OC3 AIFinder: home quiz banner + 3-step guided quiz & cart conversion log.
 */
class ControllerExtensionModuleAifinder extends Controller {
	public function injectBanner(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aifinder_status')) {
			return;
		}
		$quizUrl = html_entity_decode($this->url->link('extension/module/aifinder', '', true), ENT_QUOTES, 'UTF-8');
		$headline = trim((string)$this->config->get('module_aifinder_headline')) ?: 'Not sure what fits best? Take our 15-second AI Product Finder Quiz';
		$banner = '<div id="aifinder-home-cta" class="container" style="margin-top:15px;margin-bottom:15px;"><div class="well" style="display:flex;flex-wrap:wrap;align-items:center;justify-content:space-between;gap:12px;border-left:4px solid #337ab7;">'
			. '<div><span class="label label-primary">AI Shopping Concierge</span><h4 style="margin:6px 0 4px;">' . htmlspecialchars($headline, ENT_QUOTES, 'UTF-8') . '</h4><p class="text-muted small" style="margin:0;">Answer 3 quick questions about your use case, budget, and priority to see ranked best-fit matches.</p></div>'
			. '<a href="' . htmlspecialchars($quizUrl, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary btn-lg"><i class="fa fa-compass"></i> Start Product Quiz</a>'
			. '</div></div>';
		$pos = stripos($output, '<div id="common-home"');
		if ($pos !== false) {
			$output = substr_replace($output, $banner, $pos, 0);
		} else {
			$output = $banner . $output;
		}
	}

	private function aiSummaryLine($useCase, $budget, $priority, $topNames, $mode, $apiKey) {
		if ($mode === 'local' || $apiKey === '' || !$topNames || !function_exists('curl_init')) {
			return '';
		}
		$prompt = "In 1 short friendly sentence (<25 words), explain why " . $topNames[0] . " fits a shopper seeking use_case={$useCase}, budget={$budget}, priority={$priority}.";
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey),
				CURLOPT_POSTFIELDS => json_encode(array('model' => 'gpt-4o-mini', 'messages' => array(array('role' => 'user', 'content' => $prompt)))),
				CURLOPT_TIMEOUT => 6
			));
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				return trim((string)($d['choices'][0]['message']['content'] ?? ''));
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
				CURLOPT_POSTFIELDS => json_encode(array('contents' => array(array('parts' => array(array('text' => $prompt)))))),
				CURLOPT_TIMEOUT => 6
			));
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				return trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
			}
		}
		return '';
	}

	public function trackCart() {
		$logId = (int)($this->request->post['log_id'] ?? 0);
		if ($logId > 0) {
			$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aifinder_log'")->row;
			if ($tbl) {
				$this->db->query("UPDATE `" . DB_PREFIX . "aifinder_log` SET `added_to_cart` = '1' WHERE `log_id` = '" . $logId . "'");
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('ok' => true)));
	}

	public function index() {
		$this->document->setTitle('AI Guided Product Finder Quiz');
		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');
		$this->load->model('tool/image');

		$useCase = (string)($this->request->post['use_case'] ?? ($this->request->get['use_case'] ?? ''));
		$budget = (string)($this->request->post['budget'] ?? ($this->request->get['budget'] ?? ''));
		$priority = (string)($this->request->post['priority'] ?? ($this->request->get['priority'] ?? ''));
		$submitted = $useCase !== '' && $budget !== '' && $priority !== '';

		$langId = (int)$this->config->get('config_language_id');
		$currency = !empty($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency');
		$results = array();
		$logId = 0;
		$aiSummary = '';

		$useCaseMap = array(
			'work'        => array('laptop', 'macbook', 'desktop', 'monitor', 'cinema', 'vaio', 'pro', 'pc', 'mac'),
			'portable'    => array('tablet', 'galaxy', 'air', 'mini', 'ipod', 'shuffle', 'nano', 'touch', 'wireless'),
			'photo'       => array('camera', 'eos', 'nikon', 'canon', 'lens', 'd300', '5d', 'photo'),
			'accessories' => array('phone', 'iphone', 'palm', 'treo', 'htc', 'case', 'touch', 'mp3')
		);

		if ($submitted) {
			$rows = $this->db->query("SELECT p.product_id, p.price, p.image, p.quantity, p.model, pd.name, pd.description,
					(SELECT AVG(r.rating) FROM `" . DB_PREFIX . "review` r WHERE r.product_id = p.product_id AND r.status = '1') AS avg_rating,
					(SELECT GROUP_CONCAT(cd.name SEPARATOR ' ') FROM `" . DB_PREFIX . "product_to_category` ptc
					 LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = ptc.category_id AND cd.language_id = '" . $langId . "')
					 WHERE ptc.product_id = p.product_id) AS cats
				FROM `" . DB_PREFIX . "product` p
				LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
				WHERE p.status = '1' AND p.quantity > 0")->rows;

			$kws = $useCaseMap[$useCase] ?? $useCaseMap['work'];
			foreach ($rows as $r) {
				$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
				$hay = mb_strtolower($cleanName . ' ' . $r['model'] . ' ' . ($r['cats'] ?? '') . ' ' . strip_tags(html_entity_decode((string)$r['description'], ENT_QUOTES, 'UTF-8')));
				$price = (float)$r['price'];
				$rating = (float)($r['avg_rating'] ?: 4.0);
				$reasons = array();

				$ucHits = 0;
				foreach ($kws as $kw) {
					if (strpos($hay, $kw) !== false) $ucHits++;
				}
				$ucScore = min(48, $ucHits * 18 + ($ucHits > 0 ? 12 : 6));
				if ($ucHits > 0) $reasons[] = 'Strong match for ' . $useCase;

				$budgetScore = 20;
				if ($budget === 'under_150') {
					$budgetScore = $price <= 150 ? 28 : ($price <= 300 ? 12 : 2);
				} elseif ($budget === 'mid_range') {
					$budgetScore = ($price >= 120 && $price <= 650) ? 28 : 10;
				} elseif ($budget === 'premium') {
					$budgetScore = $price >= 550 ? 28 : 10;
				}
				if ($budgetScore >= 25) $reasons[] = 'Fits target budget tier';

				$prioScore = 10;
				if ($priority === 'rating') {
					$prioScore = (int)min(24, round(($rating / 5.0) * 24));
					if ($rating >= 4.0) $reasons[] = 'High buyer rating (' . number_format($rating, 1) . '/5)';
				} elseif ($priority === 'value') {
					$prioScore = $price > 0 ? (int)max(8, min(24, round(24 - min(16, $price / 80)))) : 12;
					$reasons[] = 'High value-to-price ratio';
				} else {
					$prioScore = min(24, (int)round(strlen($hay) > 250 ? 22 : 14));
					$reasons[] = 'Detailed spec profile';
				}

				$fitPct = max(45, min(99, $ucScore + $budgetScore + $prioScore));
				$results[] = array(
					'product_id' => (int)$r['product_id'],
					'name'       => $cleanName,
					'price_text' => $this->currency->format($price, $currency),
					'thumb'      => $r['image'] ? $this->model_tool_image->resize($r['image'], 200, 200) : $this->model_tool_image->resize('placeholder.png', 200, 200),
					'href'       => $this->url->link('product/product', 'product_id=' . (int)$r['product_id']),
					'fit'        => $fitPct,
					'reason'     => implode(' | ', $reasons) ?: 'In-stock catalog match'
				);
			}
			usort($results, function ($a, $b) { return $b['fit'] <=> $a['fit']; });
			$results = array_slice($results, 0, 4);

			if ($results) {
				$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aifinder_log'")->row;
				if ($tbl) {
					$this->db->query("INSERT INTO `" . DB_PREFIX . "aifinder_log` SET
						`use_case` = '" . $this->db->escape($useCase) . "',
						`budget_tier` = '" . $this->db->escape($budget) . "',
						`priority_mode` = '" . $this->db->escape($priority) . "',
						`top_product_id` = '" . (int)$results[0]['product_id'] . "',
						`top_product_name` = '" . $this->db->escape($results[0]['name']) . "',
						`top_score` = '" . (int)$results[0]['fit'] . "',
						`added_to_cart` = '0',
						`date_added` = NOW()");
					$logId = (int)$this->db->getLastId();
				}
				$aiSummary = $this->aiSummaryLine($useCase, $budget, $priority, array_column($results, 'name'), (string)$this->config->get('module_aifinder_mode') ?: 'local', (string)$this->config->get('module_aifinder_api_key'));
			}
		}

		$actionUrl = $this->url->link('extension/module/aifinder', '', true);
		$cartAddUrl = html_entity_decode($this->url->link('checkout/cart/add', '', true), ENT_QUOTES, 'UTF-8');
		$trackUrl = html_entity_decode($this->url->link('extension/module/aifinder/trackCart', '', true), ENT_QUOTES, 'UTF-8');

		$html = $data['header'] . '<div class="container" style="margin-top:20px;margin-bottom:30px;">'
			. '<h1><i class="fa fa-compass text-primary"></i> AI Guided Product Finder</h1>'
			. '<p class="text-muted">Answer 3 quick steps and get personalized in-stock recommendations ranked by fit score.</p>'
			. '<div class="panel panel-default"><div class="panel-body">'
			. '<form method="post" action="' . $actionUrl . '" id="aifinder-form" class="row">'
			. '<div class="col-md-4"><label>1. Primary Use Case</label><select name="use_case" class="form-control">'
			. '<option value="work"' . ($useCase === 'work' ? ' selected' : '') . '>Work, Laptops &amp; Displays</option>'
			. '<option value="portable"' . ($useCase === 'portable' ? ' selected' : '') . '>Portable Music &amp; Tablets</option>'
			. '<option value="photo"' . ($useCase === 'photo' ? ' selected' : '') . '>Cameras &amp; Photography</option>'
			. '<option value="accessories"' . ($useCase === 'accessories' ? ' selected' : '') . '>Phones &amp; Everyday Tech</option>'
			. '</select></div>'
			. '<div class="col-md-4"><label>2. Target Budget</label><select name="budget" class="form-control">'
			. '<option value="any"' . ($budget === 'any' ? ' selected' : '') . '>Any Budget</option>'
			. '<option value="under_150"' . ($budget === 'under_150' ? ' selected' : '') . '>Under $150</option>'
			. '<option value="mid_range"' . ($budget === 'mid_range' ? ' selected' : '') . '>$150 &ndash; $600</option>'
			. '<option value="premium"' . ($budget === 'premium' ? ' selected' : '') . '>$600+ Flagship</option>'
			. '</select></div>'
			. '<div class="col-md-4"><label>3. Top Priority</label><select name="priority" class="form-control">'
			. '<option value="rating"' . ($priority === 'rating' ? ' selected' : '') . '>Highest Customer Rating</option>'
			. '<option value="value"' . ($priority === 'value' ? ' selected' : '') . '>Best Value for Money</option>'
			. '<option value="specs"' . ($priority === 'specs' ? ' selected' : '') . '>Rich Features &amp; Specs</option>'
			. '</select></div>'
			. '<div class="col-xs-12" style="margin-top:15px;"><button type="submit" id="aifinder-submit" class="btn btn-primary btn-lg"><i class="fa fa-magic"></i> Find Best Matches</button></div>'
			. '</form></div></div>';

		if ($results) {
			if ($aiSummary !== '') {
				$html .= '<div class="alert alert-info"><strong>AI Advisor Note:</strong> ' . htmlspecialchars($aiSummary, ENT_QUOTES, 'UTF-8') . '</div>';
			}
			$html .= '<h3>Top Recommended Matches</h3><div class="row">';
			foreach ($results as $r) {
				$html .= '<div class="col-sm-6 col-md-3" style="margin-bottom:15px;"><div class="thumbnail" style="padding:10px;border-color:#337ab7;">'
					. '<a href="' . $r['href'] . '"><img src="' . $r['thumb'] . '" style="max-height:150px;margin:auto;" alt="' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '"/></a>'
					. '<div class="caption"><div><span class="label label-success">' . (int)$r['fit'] . '% Fit</span></div>'
					. '<h5><a href="' . $r['href'] . '">' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '</a></h5>'
					. '<p class="small text-muted">' . htmlspecialchars($r['reason'], ENT_QUOTES, 'UTF-8') . '</p>'
					. '<p><strong>' . htmlspecialchars($r['price_text'], ENT_QUOTES, 'UTF-8') . '</strong></p>'
					. '<button type="button" class="btn btn-sm btn-primary btn-block af-add-cart" data-pid="' . (int)$r['product_id'] . '"><i class="fa fa-shopping-cart"></i> Add to Cart</button>'
					. '</div></div></div>';
			}
			$html .= '</div>'
				. '<script>(function(){document.querySelectorAll(".af-add-cart").forEach(function(b){b.addEventListener("click",function(){var pid=b.getAttribute("data-pid");b.disabled=true;fetch(' . json_encode($cartAddUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"product_id="+encodeURIComponent(pid)+"&quantity=1",credentials:"same-origin"}).then(function(r){return r.json();}).then(function(j){if(j.success){b.className="btn btn-sm btn-success btn-block";b.innerHTML="Added to Cart";fetch(' . json_encode($trackUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},body:"log_id=' . $logId . '",credentials:"same-origin"});$("#cart > ul").load("index.php?route=common/cart/info ul li");}else if(j.redirect){location.href=j.redirect;}else{b.disabled=false;}});});});})();</script>';
		}
		$html .= '</div>' . $data['footer'];
		$this->response->setOutput($html);
	}
}

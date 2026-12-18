<?php
/**
 * Catalog Controller for OC3 AIVisualSearch: header camera button + Shop-by-Photo matcher.
 */
class ControllerExtensionModuleAivisualsearch extends Controller {
	public function injectHeaderButton(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aivisualsearch_status')) {
			return;
		}
		$pageUrl = html_entity_decode($this->url->link('extension/module/aivisualsearch', '', true), ENT_QUOTES, 'UTF-8');
		$btn = '<script type="text/javascript">(function(){ if(window._avsBtn) return; window._avsBtn=true; var s=document.querySelector("#search"); if(!s) return; var a=document.createElement("a"); a.href=' . json_encode($pageUrl) . '; a.title="Shop by Photo (AI Visual Search)"; a.className="btn btn-default"; a.style.marginLeft="4px"; a.innerHTML="<i class=\"fa fa-camera\"></i>"; a.id="avs-header-link"; var ig=s.querySelector(".input-group-btn"); if(ig){ ig.appendChild(a); } else { s.appendChild(a); } })();</script>';
		$output .= $btn;
	}

	private function visionCaption($bin, $mime, $mode, $apiKey) {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return '';
		}
		$b64 = base64_encode($bin);
		$prompt = 'List 5 short comma-separated keywords describing the eCommerce product type and color in this photo.';
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, array(
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey),
				CURLOPT_POSTFIELDS => json_encode(array('model' => 'gpt-4o-mini', 'messages' => array(array('role' => 'user', 'content' => array(array('type' => 'text', 'text' => $prompt), array('type' => 'image_url', 'image_url' => array('url' => 'data:' . $mime . ';base64,' . $b64))))))),
				CURLOPT_TIMEOUT => 8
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
				CURLOPT_POSTFIELDS => json_encode(array('contents' => array(array('parts' => array(array('text' => $prompt), array('inline_data' => array('mime_type' => $mime, 'data' => $b64))))))),
				CURLOPT_TIMEOUT => 8
			));
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				return trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
			}
		}
		return '';
	}

	public function index() {
		$this->document->setTitle('AI Visual Search — Shop by Photo');
		$data['header'] = $this->load->controller('common/header');
		$data['footer'] = $this->load->controller('common/footer');

		$this->load->model('tool/image');
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aivisualsearch_index'")->row;
		$langId = (int)$this->config->get('config_language_id');
		$currency = !empty($this->session->data['currency']) ? $this->session->data['currency'] : $this->config->get('config_currency');
		$results = array();
		$detectedRgb = null;
		$hint = trim(html_entity_decode((string)($this->request->post['hint'] ?? ($this->request->get['hint'] ?? '')), ENT_QUOTES, 'UTF-8'));
		$presetRgb = trim((string)($this->request->post['preset_rgb'] ?? ($this->request->get['rgb'] ?? '')));

		if (!empty($this->request->files['photo']['tmp_name']) && is_uploaded_file($this->request->files['photo']['tmp_name'])) {
			$bin = (string)file_get_contents($this->request->files['photo']['tmp_name']);
			if ($bin !== '' && function_exists('imagecreatefromstring')) {
				$img = @imagecreatefromstring($bin);
				if ($img) {
					$t = imagecreatetruecolor(8, 8);
					imagecopyresampled($t, $img, 0, 0, 0, 0, 8, 8, imagesx($img), imagesy($img));
					$sr = 0; $sg = 0; $sb = 0; $cnt = 0;
					for ($x = 0; $x < 8; $x++) for ($y = 0; $y < 8; $y++) {
						$c = imagecolorat($t, $x, $y);
						$pr = ($c >> 16) & 0xFF; $pg = ($c >> 8) & 0xFF; $pb = $c & 0xFF;
						if ($pr > 245 && $pg > 245 && $pb > 245) continue;
						$sr += $pr; $sg += $pg; $sb += $pb; $cnt++;
					}
					$detectedRgb = $cnt ? array((int)round($sr / $cnt), (int)round($sg / $cnt), (int)round($sb / $cnt)) : array(210, 210, 210);
					imagedestroy($t); imagedestroy($img);
				}
			}
			$cap = $this->visionCaption($bin, (string)($this->request->files['photo']['type'] ?? 'image/jpeg'), (string)$this->config->get('module_aivisualsearch_mode') ?: 'local', (string)$this->config->get('module_aivisualsearch_api_key'));
			if ($cap !== '') $hint = trim($hint . ' ' . $cap);
		} elseif (preg_match('/^(\d+),(\d+),(\d+)$/', $presetRgb, $m)) {
			$detectedRgb = array((int)$m[1], (int)$m[2], (int)$m[3]);
		}

		if ($tbl && ($detectedRgb !== null || $hint !== '')) {
			$rgb = $detectedRgb ?: array(180, 180, 180);
			$rows = $this->db->query("SELECT vi.*, pd.name, p.price, p.image
				FROM `" . DB_PREFIX . "aivisualsearch_index` vi
				INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = vi.product_id AND p.status = '1' AND p.quantity > 0)
				LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')")->rows;
			$terms = array_filter(preg_split('/[^a-z0-9]+/', mb_strtolower($hint), -1, PREG_SPLIT_NO_EMPTY) ?: array(), function ($w) { return strlen($w) >= 2; });
			foreach ($rows as $r) {
				$dist = sqrt(pow($rgb[0] - (int)$r['avg_r'], 2) + pow($rgb[1] - (int)$r['avg_g'], 2) + pow($rgb[2] - (int)$r['avg_b'], 2));
				$colorScore = max(0.0, 1.0 - ($dist / 442.0));
				$kwScore = 0.0;
				$hay = mb_strtolower((string)$r['tags_text']);
				foreach ($terms as $t) {
					if (strpos($hay, $t) !== false) $kwScore += 0.35;
				}
				$total = round(min(0.99, ($terms ? 0.55 * $colorScore + min(0.65, $kwScore) : $colorScore)), 2);
				$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
				$results[] = array(
					'product_id'  => (int)$r['product_id'],
					'name'        => $cleanName,
					'color_label' => (string)$r['color_label'],
					'price_text'  => $this->currency->format((float)$r['price'], $currency),
					'thumb'       => $r['image'] ? $this->model_tool_image->resize($r['image'], 200, 200) : $this->model_tool_image->resize('placeholder.png', 200, 200),
					'href'        => $this->url->link('product/product', 'product_id=' . (int)$r['product_id']),
					'score'       => $total
				);
			}
			usort($results, function ($a, $b) { return $b['score'] <=> $a['score']; });
			$results = array_slice($results, 0, 8);
		}

		$actionUrl = $this->url->link('extension/module/aivisualsearch', '', true);
		$html = $data['header'] . '<div class="container" style="margin-top:20px;margin-bottom:30px;">'
			. '<h1><i class="fa fa-camera text-primary"></i> AI Visual Search &mdash; Shop by Photo</h1>'
			. '<p class="text-muted">Upload a product photo or choose a color/style swatch to find visually matching in-stock products.</p>'
			. '<div class="panel panel-default"><div class="panel-body">'
			. '<form method="post" action="' . $actionUrl . '" enctype="multipart/form-data" class="row">'
			. '<div class="col-md-4"><label>Upload Photo (PNG/JPG)</label><input type="file" name="photo" accept="image/*" class="form-control"/></div>'
			. '<div class="col-md-3"><label>Visual Style / Item Hint</label><input type="text" name="hint" value="' . htmlspecialchars($hint, ENT_QUOTES, 'UTF-8') . '" class="form-control" placeholder="e.g. silver laptop"/></div>'
			. '<div class="col-md-3"><label>Quick Color Preset</label><select name="preset_rgb" class="form-control"><option value="">-- From Uploaded Photo --</option><option value="220,225,230"' . ($presetRgb === '220,225,230' ? ' selected' : '') . '>Silver / White Hardware</option><option value="40,42,46"' . ($presetRgb === '40,42,46' ? ' selected' : '') . '>Matte Black Electronics</option><option value="130,90,60"' . ($presetRgb === '130,90,60' ? ' selected' : '') . '>Warm Espresso / Craft</option></select></div>'
			. '<div class="col-md-2"><label>&nbsp;</label><button type="submit" id="avs-submit-btn" class="btn btn-primary btn-block"><i class="fa fa-search"></i> Match</button></div>'
			. '</form></div></div>';

		if ($results) {
			$rgbBadge = $detectedRgb ? ' <span class="label label-default">RGB(' . implode(',', $detectedRgb) . ')</span>' : '';
			$html .= '<h3>Visual Matches' . $rgbBadge . '</h3><div class="row">';
			foreach ($results as $r) {
				$html .= '<div class="col-sm-6 col-md-3" style="margin-bottom:15px;"><div class="thumbnail" style="padding:10px;border-color:#337ab7;">'
					. '<a href="' . $r['href'] . '"><img src="' . $r['thumb'] . '" style="max-height:150px;margin:auto;" alt="' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '"/></a>'
					. '<div class="caption"><h5><a href="' . $r['href'] . '">' . htmlspecialchars($r['name'], ENT_QUOTES, 'UTF-8') . '</a></h5>'
					. '<p class="text-muted small">' . htmlspecialchars($r['color_label'], ENT_QUOTES, 'UTF-8') . '</p>'
					. '<p><strong>' . htmlspecialchars($r['price_text'], ENT_QUOTES, 'UTF-8') . '</strong> <span class="label label-success pull-right">Match ' . (int)($r['score'] * 100) . '%</span></p>'
					. '</div></div></div>';
			}
			$html .= '</div>';
		}
		$html .= '</div>' . $data['footer'];
		$this->response->setOutput($html);
	}
}

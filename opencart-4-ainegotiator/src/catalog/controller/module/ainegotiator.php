<?php
namespace Opencart\Catalog\Controller\Extension\Ainegotiator\Module;
/**
 * Catalog Controller for AINegotiator: injects Make an Offer widget & evaluates margin offers + issues coupons.
 */
class Ainegotiator extends \Opencart\System\Engine\Controller {
	public function injectProductWidget(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_ainegotiator_status')) {
			return;
		}
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) return;

		$row = $this->db->query("SELECT `price`, `quantity` FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . $pid . "' AND `status` = '1' LIMIT 1")->row;
		$minPrice = (float)($this->config->get('module_ainegotiator_min_price') ?? 50);
		if (!$row || (int)$row['quantity'] <= 0 || (float)$row['price'] < $minPrice) {
			return;
		}

		$listPrice = (float)$row['price'];
		$suggested = number_format(round($listPrice * 0.90, 2), 2, '.', '');
		$submitUrl = str_replace('&amp;', '&', $this->url->link('extension/ainegotiator/module/ainegotiator.submitOffer', 'language=' . $this->config->get('config_language')));

		$widget = '<div id="ainegotiator-box" class="card border-primary mt-3"><div class="card-header bg-light fw-semibold">'
			. '<i class="fa-solid fa-handshake text-primary me-1"></i> Make an Offer (Instant AI Decision)</div>'
			. '<div class="card-body"><div class="row g-2 align-items-end">'
			. '<div class="col-4"><label class="form-label small mb-1">Qty</label><input type="number" id="an-qty" value="1" min="1" class="form-control form-control-sm"/></div>'
			. '<div class="col-4"><label class="form-label small mb-1">Offer Price / Unit</label><input type="number" id="an-price" value="' . $suggested . '" step="0.01" min="1" class="form-control form-control-sm"/></div>'
			. '<div class="col-4"><button type="button" id="an-submit" class="btn btn-sm btn-outline-primary w-100">Submit Offer</button></div>'
			. '<div class="col-12 mt-2"><input type="email" id="an-email" placeholder="Your email (optional for quote record)" class="form-control form-control-sm"/></div>'
			. '</div><div id="an-result" class="mt-2 small"></div></div></div>'
			. '<script>(function(){var b=document.getElementById("an-submit");if(!b)return;b.addEventListener("click",function(){b.disabled=true;'
			. 'fetch(' . json_encode($submitUrl) . ',{method:"POST",headers:{"Content-Type":"application/x-www-form-urlencoded"},credentials:"same-origin",'
			. 'body:"product_id=' . $pid . '&qty="+encodeURIComponent(document.getElementById("an-qty").value)+"&offer_price="+encodeURIComponent(document.getElementById("an-price").value)+"&email="+encodeURIComponent(document.getElementById("an-email").value)})'
			. '.then(function(r){return r.json();}).then(function(j){var rbox=document.getElementById("an-result");'
			. 'var cls=j.status==="ACCEPTED"?"alert-success":(j.status==="COUNTERED"?"alert-warning":"alert-danger");'
			. 'rbox.innerHTML="<div class=\\"alert "+cls+" mb-0 py-2\\">"+j.html+"</div>";})'
			. '.finally(function(){b.disabled=false;});});})();</script>';

		$pos = stripos($output, 'id="button-cart"');
		$formEnd = $pos !== false ? stripos($output, '</form>', $pos) : false;
		if ($formEnd !== false) {
			$output = substr_replace($output, $widget, $formEnd + 7, 0);
		} else {
			$output .= $widget;
		}
	}

	private function phraseReply(string $status, string $name, float $list, float $offer, float $counter, string $coupon, string $mode, string $apiKey): string {
		if ($status === 'ACCEPTED') {
			$base = "Offer accepted for {$name}! Apply single-use coupon {$coupon} in your Shopping Cart to lock in this deal.";
		} elseif ($status === 'COUNTERED') {
			$base = "Thanks for your offer on {$name}! We can meet in the middle at $" . number_format($counter, 2) . " per unit — adjust your offer and submit again.";
		} else {
			$base = "Your offer of $" . number_format($offer, 2) . " on {$name} (list $" . number_format($list, 2) . ") is below our minimum margin threshold of $" . number_format($counter, 2) . ".";
		}
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return $base;
		}
		$prompt = "Rewrite politely in 1 short sales sentence (<25 words): " . $base;
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$txt = trim((string)($d['choices'][0]['message']['content'] ?? ''));
				if ($txt !== '') return $txt;
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$txt = trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
				if ($txt !== '') return $txt;
			}
		}
		return $base;
	}

	public function submitOffer(): void {
		$this->response->addHeader('Content-Type: application/json');
		$pid = (int)($this->request->post['product_id'] ?? 0);
		$qty = max(1, (int)($this->request->post['qty'] ?? 1));
		$offerPrice = round((float)($this->request->post['offer_price'] ?? 0), 2);
		$email = trim((string)($this->request->post['email'] ?? 'guest@shopper.local'));

		$langId = (int)$this->config->get('config_language_id');
		$prod = $this->db->query("SELECT p.product_id, p.price, pd.name FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.product_id = '" . $pid . "' AND p.status = '1' LIMIT 1")->row;
		if (!$prod || $offerPrice <= 0) {
			$this->response->setOutput(json_encode(['status' => 'DECLINED', 'html' => 'Please enter a valid positive offer amount.']));
			return;
		}

		$listPrice = (float)$prod['price'];
		$prodName = html_entity_decode((string)$prod['name'], ENT_QUOTES, 'UTF-8');
		$maxDisc = max(1, min(60, (int)($this->config->get('module_ainegotiator_max_disc') ?? 15)));
		$effDisc = min(65, $maxDisc + ($qty >= 3 ? 3 : 0));
		$floorUnit = round($listPrice * (1.0 - ($effDisc / 100.0)), 2);

		$couponCode = '';
		$counterPrice = 0.0;
		if ($offerPrice >= $listPrice) {
			$status = 'DECLINED';
			$reply = 'Your offer meets or exceeds list price ($' . number_format($listPrice, 2) . ') — you can add directly to cart at full price!';
		} elseif ($offerPrice >= $floorUnit) {
			$status = 'ACCEPTED';
			$discountAmt = round(($listPrice - $offerPrice) * $qty, 2);
			$couponCode = 'OFFER' . strtoupper(substr(md5(uniqid((string)$pid, true)), 0, 6));
			$validHrs = max(1, (int)($this->config->get('module_ainegotiator_valid_hrs') ?? 48));
			$days = max(1, (int)ceil($validHrs / 24));
			$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
				`name` = '" . $this->db->escape('AI Offer: ' . $prodName) . "',
				`code` = '" . $this->db->escape($couponCode) . "',
				`type` = 'F',
				`discount` = '" . $discountAmt . "',
				`logged` = '0',
				`shipping` = '0',
				`total` = '0',
				`date_start` = CURDATE(),
				`date_end` = DATE_ADD(CURDATE(), INTERVAL " . $days . " DAY),
				`uses_total` = '1',
				`uses_customer` = '1',
				`status` = '1',
				`date_added` = NOW()");
			$cid = (int)$this->db->getLastId();
			$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon_product` SET `coupon_id` = '" . $cid . "', `product_id` = '" . $pid . "'");
			$reply = $this->phraseReply('ACCEPTED', $prodName, $listPrice, $offerPrice, 0.0, $couponCode, (string)($this->config->get('module_ainegotiator_mode') ?: 'local'), (string)$this->config->get('module_ainegotiator_api_key'));
		} elseif ($offerPrice >= round($floorUnit * 0.82, 2)) {
			$status = 'COUNTERED';
			$counterPrice = round(($offerPrice + $floorUnit) / 2.0, 2);
			$reply = $this->phraseReply('COUNTERED', $prodName, $listPrice, $offerPrice, $counterPrice, '', (string)($this->config->get('module_ainegotiator_mode') ?: 'local'), (string)$this->config->get('module_ainegotiator_api_key'));
		} else {
			$status = 'DECLINED';
			$counterPrice = $floorUnit;
			$reply = $this->phraseReply('DECLINED', $prodName, $listPrice, $offerPrice, $floorUnit, '', (string)($this->config->get('module_ainegotiator_mode') ?: 'local'), (string)$this->config->get('module_ainegotiator_api_key'));
		}

		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "ainegotiator_offer'")->row;
		if ($tbl) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "ainegotiator_offer` SET
				`product_id` = '" . $pid . "',
				`product_name` = '" . $this->db->escape($prodName) . "',
				`customer_email` = '" . $this->db->escape($email) . "',
				`offer_qty` = '" . $qty . "',
				`list_price` = '" . $listPrice . "',
				`offer_price` = '" . $offerPrice . "',
				`counter_price` = '" . $counterPrice . "',
				`status` = '" . $status . "',
				`coupon_code` = '" . $this->db->escape($couponCode) . "',
				`ai_reply` = '" . $this->db->escape($reply) . "',
				`date_added` = NOW()");
		}

		$html = htmlspecialchars($reply, ENT_QUOTES, 'UTF-8');
		if ($couponCode !== '') {
			$html .= ' <strong>Code: <code>' . htmlspecialchars($couponCode, ENT_QUOTES, 'UTF-8') . '</code></strong>';
		}
		$this->response->setOutput(json_encode(['status' => $status, 'coupon' => $couponCode, 'html' => $html]));
	}
}

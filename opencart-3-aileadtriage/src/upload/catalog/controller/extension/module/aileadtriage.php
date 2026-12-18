<?php
/**
 * Catalog Controller for OC3 AILeadTriage: classifies Contact Us POSTs and drafts pre-sale replies.
 */
class ControllerExtensionModuleAileadtriage extends Controller {
	public function onContactSubmit(&$route, &$args) {
		if (!(int)$this->config->get('module_aileadtriage_status')) {
			return;
		}
		if (($this->request->server['REQUEST_METHOD'] ?? 'GET') !== 'POST') {
			return;
		}
		$name = trim(html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$email = trim(html_entity_decode((string)($this->request->post['email'] ?? ''), ENT_QUOTES, 'UTF-8'));
		$enquiry = trim(html_entity_decode((string)($this->request->post['enquiry'] ?? ''), ENT_QUOTES, 'UTF-8'));
		if (strlen($enquiry) < 3) {
			return;
		}

		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aileadtriage'")->row;
		if (!$tbl) {
			return;
		}

		$lower = mb_strtolower($enquiry);
		$spamScore = 0;
		$urlCount = preg_match_all('/https?:\/\//i', $enquiry);
		if ($urlCount >= 2) $spamScore += 45;
		elseif ($urlCount === 1) $spamScore += 20;
		foreach (array('seo service', 'backlink', 'crypto', 'casino', 'whatsapp', 'telegram', 'guest post') as $sw) {
			if (strpos($lower, $sw) !== false) $spamScore += 30;
		}
		if (preg_match('/@(mailinator|tempmail|yopmail|guerrillamail)\./i', $email)) $spamScore += 40;
		$spamScore = min(100, $spamScore);

		if ($spamScore >= 55) {
			$intent = 'Likely Spam';
		} elseif (preg_match('/\b(wholesale|bulk|quote|reseller|units|discount for|b2b)\b/i', $lower)) {
			$intent = 'Wholesale Quote';
		} elseif (preg_match('/\b(order|tracking|shipped|delivery|delayed|invoice)\b/i', $lower)) {
			$intent = 'Order Inquiry';
		} elseif (preg_match('/\b(return|refund|defective|broken|exchange|warranty)\b/i', $lower)) {
			$intent = 'Support / RMA';
		} else {
			$intent = 'Pre-Sale Question';
		}

		$langId = (int)$this->config->get('config_language_id');
		$words = array_unique(array_filter(preg_split('/[^a-z0-9]+/', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: array(), function ($w) { return strlen($w) >= 4; }));
		$matched = array();
		if ($words) {
			$prods = $this->db->query("SELECT p.product_id, pd.name, p.price FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1' AND p.quantity > 0")->rows;
			foreach ($prods as $pr) {
				$pn = html_entity_decode((string)$pr['name'], ENT_QUOTES, 'UTF-8');
				$pnl = mb_strtolower($pn);
				foreach ($words as $w) {
					if (strpos($pnl, $w) !== false) {
						$matched[] = $pn . ' ($' . number_format((float)$pr['price'], 2) . ')';
						break;
					}
				}
				if (count($matched) >= 3) break;
			}
		}
		$matchedStr = implode(', ', $matched);

		$greet = 'Hi ' . ($name ?: 'there') . ',';
		if ($intent === 'Likely Spam') {
			$draft = 'Flagged as spam -- auto-quarantined, no outbound reply needed.';
		} elseif ($intent === 'Wholesale Quote') {
			$draft = $greet . ' thanks for reaching out regarding bulk pricing! ' . ($matchedStr ? 'Relevant in-stock items include: ' . $matchedStr . '. ' : '') . 'Please confirm your target quantity and shipping ZIP so we can prepare a tiered quote today.';
		} elseif ($intent === 'Order Inquiry') {
			$draft = $greet . ' we received your order status inquiry and our fulfillment desk is checking dispatch tracking now.';
		} elseif ($intent === 'Support / RMA') {
			$draft = $greet . ' sorry for the trouble -- please reply with your Order ID and we will prioritize a replacement or resolution right away.';
		} else {
			$draft = $greet . ' thanks for your pre-sale question! ' . ($matchedStr ? 'We checked current stock for ' . $matchedStr . ' and both are ready to ship immediately.' : 'Our team has logged your product compatibility question and will confirm shortly.');
		}

		$mode = (string)($this->config->get('module_aileadtriage_mode') ?: 'local');
		$apiKey = (string)$this->config->get('module_aileadtriage_api_key');
		if ($intent !== 'Likely Spam' && $mode !== 'local' && $apiKey !== '' && function_exists('curl_init')) {
			$prompt = "Draft a concise polite eCommerce support reply (<40 words) for intent={$intent}, customer={$name}, matched_products={$matchedStr}. Inquiry: " . mb_substr($enquiry, 0, 500);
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
					$t = trim((string)($d['choices'][0]['message']['content'] ?? ''));
					if ($t !== '') $draft = $t;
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
					$t = trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
					if ($t !== '') $draft = $t;
				}
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "aileadtriage` SET
			`customer_name` = '" . $this->db->escape($name) . "',
			`customer_email` = '" . $this->db->escape($email) . "',
			`enquiry` = '" . $this->db->escape($enquiry) . "',
			`intent_label` = '" . $this->db->escape($intent) . "',
			`spam_score` = '" . $spamScore . "',
			`matched_products` = '" . $this->db->escape(substr($matchedStr, 0, 255)) . "',
			`draft_reply` = '" . $this->db->escape($draft) . "',
			`status` = 'NEW',
			`date_added` = NOW()");
	}
}

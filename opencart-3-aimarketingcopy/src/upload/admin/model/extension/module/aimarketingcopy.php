<?php
/**
 * Admin Model for OC3 AIMarketingCopy: builds Marketing > Mail HTML, social captions & ad copy from catalog SKUs.
 */
class ModelExtensionModuleAimarketingcopy extends Model {
	public function ensureTables() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aimarketingcopy_draft` (
			`draft_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`product_name` varchar(255) NOT NULL,
			`tone` varchar(32) NOT NULL DEFAULT 'benefit',
			`email_subject` varchar(255) NOT NULL,
			`email_html` text NOT NULL,
			`social_text` text NOT NULL,
			`ads_text` text NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`draft_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getActiveProducts($limit = 60) {
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT p.product_id, pd.name, p.price FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1' ORDER BY pd.name ASC LIMIT " . max(1, (int)$limit))->rows;
	}

	public function generateKit($productId, $tone = 'benefit') {
		$this->ensureTables();
		$productId = (int)$productId;
		$langId = (int)$this->config->get('config_language_id');
		$currency = (string)($this->config->get('config_currency') ?: 'USD');
		$storeName = (string)($this->config->get('config_name') ?: 'Our Store');

		$p = $this->db->query("SELECT p.product_id, p.price, p.model, p.quantity, pd.name, pd.description,
			(SELECT COUNT(*) FROM `" . DB_PREFIX . "review` r WHERE r.product_id = p.product_id AND r.status = '1') AS rev_cnt
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.product_id = '" . $productId . "' LIMIT 1")->row;
		if (!$p) return array();

		$attrs = $this->db->query("SELECT ad.name, pa.text FROM `" . DB_PREFIX . "product_attribute` pa INNER JOIN `" . DB_PREFIX . "attribute_description` ad ON (ad.attribute_id = pa.attribute_id AND ad.language_id = '" . $langId . "') WHERE pa.product_id = '" . $productId . "' AND pa.language_id = '" . $langId . "' LIMIT 4")->rows;
		$specsList = array();
		foreach ($attrs as $a) {
			$specsList[] = html_entity_decode((string)$a['name'], ENT_QUOTES, 'UTF-8') . ': ' . html_entity_decode((string)$a['text'], ENT_QUOTES, 'UTF-8');
		}

		$name = html_entity_decode((string)$p['name'], ENT_QUOTES, 'UTF-8');
		$priceFmt = $this->currency->format((float)$p['price'], $currency);
		$link = HTTP_CATALOG . 'index.php?route=product/product&product_id=' . $productId;
		$plainDesc = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode((string)$p['description'], ENT_QUOTES, 'UTF-8'))));
		$snippet = mb_substr($plainDesc ?: ($name . ' -- ready for immediate dispatch from ' . $storeName . '.'), 0, 180);

		if ($tone === 'urgency') {
			$subject = "In Stock Now: {$name} ({$priceFmt}) -- Limited Quantities";
			$hook = "Secure {$name} at {$priceFmt} while inventory remains in stock.";
		} elseif ($tone === 'specs') {
			$subject = "Spec Breakdown: {$name} ({$p['model']}) Starting at {$priceFmt}";
			$hook = "Built around " . ($specsList ? implode(' | ', array_slice($specsList, 0, 2)) : "verified hardware specs") . ".";
		} else {
			$subject = "Upgrade Your Setup with {$name} ({$priceFmt})";
			$hook = "Discover why shoppers pick {$name} at {$storeName} ({$priceFmt}).";
		}

		$specHtml = '';
		if ($specsList) {
			$specHtml = '<ul style="margin:10px 0;padding-left:20px;">';
			foreach ($specsList as $sp) $specHtml .= '<li>' . htmlspecialchars($sp, ENT_QUOTES, 'UTF-8') . '</li>';
			$specHtml .= '</ul>';
		}
		$emailHtml = '<div style="font-family:Arial,sans-serif;max-width:600px;border:1px solid #e5e7eb;border-radius:8px;padding:20px;">'
			. '<h2 style="margin-top:0;color:#111827;">' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . ' &mdash; ' . htmlspecialchars($priceFmt, ENT_QUOTES, 'UTF-8') . '</h2>'
			. '<p style="color:#374151;">' . htmlspecialchars($hook, ENT_QUOTES, 'UTF-8') . ' ' . htmlspecialchars($snippet, ENT_QUOTES, 'UTF-8') . '</p>'
			. $specHtml
			. '<p><a href="' . htmlspecialchars($link, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;background:#2563eb;color:#fff;padding:10px 18px;border-radius:6px;text-decoration:none;font-weight:bold;">Shop ' . htmlspecialchars($name, ENT_QUOTES, 'UTF-8') . '</a></p>'
			. '</div>';

		$social = "[X / LinkedIn]\n" . $hook . "\nSpecs: " . ($specsList ? implode(' | ', $specsList) : $p['model']) . "\nOrder now: " . $link . " #OpenCart #eCommerce";
		$ads = "Ad Variant 1: " . mb_substr($name, 0, 28) . " | In Stock {$priceFmt}\n  Desc: {$hook} Ships direct from {$storeName}.\n"
			. "Ad Variant 2: Shop {$name} Today | {$priceFmt}\n  Desc: " . ($specsList ? $specsList[0] . '. ' : '') . "Fast checkout and verified stock.";

		$mode = (string)($this->config->get('module_aimarketingcopy_mode') ?: 'local');
		$apiKey = (string)$this->config->get('module_aimarketingcopy_api_key');
		if ($mode !== 'local' && $apiKey !== '' && function_exists('curl_init')) {
			$prompt = "Return JSON {\"subject\":\"...\",\"social\":\"...\",\"ads\":\"...\"} for product {$name}, price {$priceFmt}, tone {$tone}, specs: " . implode(', ', $specsList);
			$raw = '';
			if ($mode === 'openai') {
				$ch = curl_init('https://api.openai.com/v1/chat/completions');
				curl_setopt_array($ch, array(
					CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
					CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey),
					CURLOPT_POSTFIELDS => json_encode(array('model' => 'gpt-4o-mini', 'response_format' => array('type' => 'json_object'), 'messages' => array(array('role' => 'user', 'content' => $prompt)))),
					CURLOPT_TIMEOUT => 8
				));
				$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
				if ($resp && $code === 200) { $d = json_decode((string)$resp, true); $raw = (string)($d['choices'][0]['message']['content'] ?? ''); }
			} elseif ($mode === 'gemini') {
				$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
				curl_setopt_array($ch, array(
					CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
					CURLOPT_HTTPHEADER => array('Content-Type: application/json'),
					CURLOPT_POSTFIELDS => json_encode(array('contents' => array(array('parts' => array(array('text' => $prompt)))))),
					CURLOPT_TIMEOUT => 8
				));
				$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
				if ($resp && $code === 200) { $d = json_decode((string)$resp, true); $raw = (string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''); }
			}
			if (preg_match('/\{.*\}/s', $raw, $m)) {
				$j = json_decode($m[0], true);
				if (is_array($j)) {
					if (!empty($j['subject'])) $subject = (string)$j['subject'];
					if (!empty($j['social'])) $social = (string)$j['social'];
					if (!empty($j['ads'])) $ads = is_array($j['ads']) ? json_encode($j['ads']) : (string)$j['ads'];
				}
			}
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "aimarketingcopy_draft` SET
			`product_id` = '" . $productId . "',
			`product_name` = '" . $this->db->escape($name) . "',
			`tone` = '" . $this->db->escape($tone) . "',
			`email_subject` = '" . $this->db->escape($subject) . "',
			`email_html` = '" . $this->db->escape($emailHtml) . "',
			`social_text` = '" . $this->db->escape($social) . "',
			`ads_text` = '" . $this->db->escape($ads) . "',
			`date_added` = NOW()");

		return $this->getLatestDraft() ?: array();
	}

	public function getLatestDraft() {
		$this->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aimarketingcopy_draft` ORDER BY `draft_id` DESC LIMIT 1")->row;
		return $row ?: null;
	}

	public function getDrafts($limit = 15) {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aimarketingcopy_draft` ORDER BY `draft_id` DESC LIMIT " . max(1, (int)$limit))->rows;
	}
}

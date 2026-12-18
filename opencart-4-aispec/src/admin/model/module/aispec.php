<?php
namespace Opencart\Admin\Model\Extension\Aispec\Module;
/**
 * Admin Model for AISpec: extracts structured product specs from descriptions into oc_product_attribute.
 */
class Aispec extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aispec_queue` (
			`spec_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`product_name` varchar(255) NOT NULL DEFAULT '',
			`extracted_json` text NOT NULL,
			`attr_count` int(11) NOT NULL DEFAULT '0',
			`status` varchar(16) NOT NULL DEFAULT 'PENDING',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`spec_id`),
			UNIQUE KEY `uniq_prod` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function extractWithLlm(string $text, string $mode, string $apiKey): array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return [];
		}
		$prompt = "Extract up to 6 concise hardware/product specifications as a flat JSON object {\"Key\":\"Value\"} from this description:\n" . mb_substr($text, 0, 1200);
		$raw = '';
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'response_format' => ['type' => 'json_object'], 'messages' => [['role' => 'user', 'content' => $prompt]]]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$raw = (string)($d['choices'][0]['message']['content'] ?? '');
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$raw = (string)($d['candidates'][0]['content']['parts'][0]['text'] ?? '');
			}
		}
		if (preg_match('/\{.*\}/s', $raw, $m)) {
			$decoded = json_decode($m[0], true);
			if (is_array($decoded)) {
				$clean = [];
				foreach ($decoded as $k => $v) {
					if (is_scalar($v) && trim((string)$v) !== '') {
						$clean[substr(trim((string)$k), 0, 64)] = trim((string)$v);
					}
				}
				return array_slice($clean, 0, 6, true);
			}
		}
		return [];
	}

	public function extractFromText(string $name, string $model, string $description, string $mode = 'local', string $apiKey = ''): array {
		$plain = trim(preg_replace('/\s+/', ' ', strip_tags(html_entity_decode($description, ENT_QUOTES, 'UTF-8'))));
		if ($mode !== 'local' && $apiKey !== '' && $plain !== '') {
			$llm = $this->extractWithLlm($name . ' - ' . $plain, $mode, $apiKey);
			if ($llm) return $llm;
		}
		$specs = [];
		$hay = $name . ' ' . $plain;
		if (preg_match('/\b(\d+(?:\.\d+)?)\s*(?:"|inch(?:es)?)\b/i', $hay, $m)) {
			$specs['Display Size'] = $m[1] . '"';
		}
		if (preg_match('/\b(Intel[^.,;]{2,30}|AMD[^.,;]{2,30}|Apple\s+M\d[^.,;]{0,20}|Core\s+(?:2\s+Duo|i[3579])[^.,;]{0,20})\b/i', $hay, $m)) {
			$specs['Processor'] = trim($m[1]);
		}
		if (preg_match('/\b(\d+\s*(?:GB|MB))\s*(?:RAM|DDR\d*|Memory)?\b/i', $hay, $m)) {
			$specs['Memory'] = strtoupper(str_replace(' ', '', $m[1]));
		}
		if (preg_match('/\b(\d+(?:\.\d+)?\s*(?:TB|GB))\s*(?:SSD|HDD|Hard\s*Drive|Flash|Storage)\b/i', $hay, $m)) {
			$specs['Storage'] = trim($m[0]);
		}
		if (preg_match('/\b(\d+(?:\.\d+)?\s*(?:MP|Megapixel))\b/i', $hay, $m)) {
			$specs['Camera Resolution'] = trim($m[1]);
		}
		if (preg_match('/\b(Wi-?Fi(?:\s*\d+)?|Bluetooth(?:\s*[\d.]+)?|USB-?C|HDMI|Touchscreen)\b/i', $hay, $m)) {
			$specs['Connectivity'] = trim($m[1]);
		}
		if (preg_match('/\b(Silver|Black|White|Space\s*Gray|Blue|Red|Aluminum|Aluminium)\b/i', $hay, $m)) {
			$specs['Finish / Color'] = ucfirst(strtolower(trim($m[1])));
		}
		if (empty($specs) && $model !== '') {
			$specs['Model Code'] = trim($model);
		}
		return array_slice($specs, 0, 6, true);
	}

	public function scanCatalog(): int {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$mode = (string)($this->config->get('module_aispec_mode') ?: 'local');
		$apiKey = (string)$this->config->get('module_aispec_api_key');

		$rows = $this->db->query("SELECT p.product_id, p.model, pd.name, pd.description
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.status = '1' ORDER BY p.product_id ASC")->rows;

		$cnt = 0;
		foreach ($rows as $r) {
			$pid = (int)$r['product_id'];
			$cleanName = html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8');
			$specs = $this->extractFromText($cleanName, (string)$r['model'], (string)$r['description'], $mode, $apiKey);
			if (!$specs) continue;

			$existing = $this->db->query("SELECT `status` FROM `" . DB_PREFIX . "aispec_queue` WHERE `product_id` = '" . $pid . "' LIMIT 1")->row;
			$status = ($existing && $existing['status'] === 'APPLIED') ? 'APPLIED' : 'PENDING';
			$json = json_encode($specs, JSON_UNESCAPED_UNICODE);

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "aispec_queue` SET
				`product_id` = '" . $pid . "',
				`product_name` = '" . $this->db->escape($cleanName) . "',
				`extracted_json` = '" . $this->db->escape($json) . "',
				`attr_count` = '" . count($specs) . "',
				`status` = '" . $status . "',
				`date_added` = NOW()");
			$cnt++;
		}
		return $cnt;
	}

	private function ensureAttributeGroup(int $langId): int {
		$row = $this->db->query("SELECT `attribute_group_id` FROM `" . DB_PREFIX . "attribute_group_description` WHERE `name` = 'AI Extracted Specs' AND `language_id` = '" . $langId . "' LIMIT 1")->row;
		if ($row) return (int)$row['attribute_group_id'];
		$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_group` SET `sort_order` = '9'");
		$gid = (int)$this->db->getLastId();
		$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_group_description` SET `attribute_group_id` = '" . $gid . "', `language_id` = '" . $langId . "', `name` = 'AI Extracted Specs'");
		return $gid;
	}

	private function ensureAttributeId(string $attrName, int $groupId, int $langId): int {
		$row = $this->db->query("SELECT `attribute_id` FROM `" . DB_PREFIX . "attribute_description` WHERE `name` = '" . $this->db->escape($attrName) . "' AND `language_id` = '" . $langId . "' LIMIT 1")->row;
		if ($row) return (int)$row['attribute_id'];
		$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute` SET `attribute_group_id` = '" . $groupId . "', `sort_order` = '1'");
		$aid = (int)$this->db->getLastId();
		$this->db->query("INSERT INTO `" . DB_PREFIX . "attribute_description` SET `attribute_id` = '" . $aid . "', `language_id` = '" . $langId . "', `name` = '" . $this->db->escape(substr($attrName, 0, 64)) . "'");
		return $aid;
	}

	public function applyAllPending(): int {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aispec_queue` WHERE `status` = 'PENDING'")->rows;
		if (!$rows) return 0;
		$gid = $this->ensureAttributeGroup($langId);
		$applied = 0;
		foreach ($rows as $row) {
			$specs = json_decode((string)$row['extracted_json'], true);
			if (!is_array($specs) || !$specs) continue;
			foreach ($specs as $k => $v) {
				$aid = $this->ensureAttributeId((string)$k, $gid, $langId);
				$this->db->query("REPLACE INTO `" . DB_PREFIX . "product_attribute` SET
					`product_id` = '" . (int)$row['product_id'] . "',
					`attribute_id` = '" . $aid . "',
					`language_id` = '" . $langId . "',
					`text` = '" . $this->db->escape((string)$v) . "'");
			}
			$this->db->query("UPDATE `" . DB_PREFIX . "aispec_queue` SET `status` = 'APPLIED' WHERE `spec_id` = '" . (int)$row['spec_id'] . "'");
			$applied++;
		}
		return $applied;
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aispec_queue`")->row['c'] ?? 0);
		$applied = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aispec_queue` WHERE `status` = 'APPLIED'")->row['c'] ?? 0);
		return ['total' => $total, 'applied' => $applied, 'pending' => $total - $applied];
	}

	public function getQueue(int $limit = 25): array {
		$this->ensureTables();
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aispec_queue` ORDER BY `spec_id` ASC LIMIT " . max(1, $limit))->rows;
		foreach ($rows as &$r) {
			$r['specs'] = json_decode((string)$r['extracted_json'], true) ?: [];
		}
		return $rows;
	}
}

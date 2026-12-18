<?php
namespace Opencart\Admin\Model\Extension\Aitranslate\Module;
/**
 * Admin Model for AITranslate: HTML-safe OpenAI/Gemini + local glossary catalog translator into oc_product_description.
 */
class Aitranslate extends \Opencart\System\Engine\Model {
	private array $glossary = [
		'es' => ['Laptop' => 'Portátil', 'Computer' => 'Computadora', 'Camera' => 'Cámara', 'Phone' => 'Teléfono', 'Monitor' => 'Monitor', 'Buy' => 'Comprar', 'Memory' => 'Memoria', 'Display' => 'Pantalla', 'Storage' => 'Almacenamiento', 'Battery' => 'Batería', 'Lightweight' => 'Ligero', 'Free shipping' => 'Envío gratis'],
		'fr' => ['Laptop' => 'Ordinateur portable', 'Computer' => 'Ordinateur', 'Camera' => 'Appareil photo', 'Phone' => 'Téléphone', 'Monitor' => 'Écran', 'Buy' => 'Acheter', 'Memory' => 'Mémoire', 'Display' => 'Écran', 'Storage' => 'Stockage', 'Battery' => 'Batterie', 'Lightweight' => 'Léger', 'Free shipping' => 'Livraison gratuite'],
		'de' => ['Laptop' => 'Laptop', 'Computer' => 'Computer', 'Camera' => 'Kamera', 'Phone' => 'Telefon', 'Monitor' => 'Monitor', 'Buy' => 'Kaufen', 'Memory' => 'Arbeitsspeicher', 'Display' => 'Display', 'Storage' => 'Speicher', 'Battery' => 'Akku', 'Lightweight' => 'Leichtgewicht', 'Free shipping' => 'Kostenloser Versand']
	];

	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aitranslate_log` (
			`trans_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`source_lang` varchar(16) NOT NULL,
			`target_lang` varchar(16) NOT NULL,
			`source_name` varchar(255) NOT NULL,
			`translated_name` varchar(255) NOT NULL,
			`translated_meta` varchar(255) NOT NULL DEFAULT '',
			`translated_html` mediumtext NOT NULL,
			`written_to_db` tinyint(1) NOT NULL DEFAULT '0',
			`engine_mode` varchar(32) NOT NULL DEFAULT 'local',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`trans_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function translateViaLlm(string $targetCode, string $name, string $descHtml, string $metaDesc, string $mode, string $apiKey): ?array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return null;
		}
		$prompt = "Translate the following eCommerce product fields into language code '{$targetCode}', preserving all HTML tags in description verbatim. Reply as strict JSON {\"name\":\"...\",\"meta_description\":\"...\",\"description\":\"...\"}.\nName: {$name}\nMeta: {$metaDesc}\nDescription HTML: " . mb_substr($descHtml, 0, 2200);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'temperature' => 0.1]),
				CURLOPT_TIMEOUT => 10
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (preg_match('/\{.*\}/s', (string)($d['choices'][0]['message']['content'] ?? ''), $m)) {
					$j = json_decode($m[0], true);
					if (is_array($j) && !empty($j['name'])) return $j;
				}
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
				CURLOPT_TIMEOUT => 10
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (preg_match('/\{.*\}/s', (string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''), $m)) {
					$j = json_decode($m[0], true);
					if (is_array($j) && !empty($j['name'])) return $j;
				}
			}
		}
		return null;
	}

	private function applyGlossaryHtml(string $html, string $lang2): string {
		$map = $this->glossary[$lang2] ?? $this->glossary['es'];
		$parts = preg_split('/(<[^>]+>)/', $html, -1, PREG_SPLIT_DELIM_CAPTURE) ?: [$html];
		foreach ($parts as &$part) {
			if ($part === '' || $part[0] === '<') {
				continue;
			}
			foreach ($map as $en => $tr) {
				$part = str_ireplace($en, $tr, $part);
			}
		}
		return implode('', $parts);
	}

	public function translateProduct(int $productId, string $targetCode, string $mode = 'local', string $apiKey = ''): array {
		$this->ensureTables();
		$srcLangId = (int)$this->config->get('config_language_id');
		$srcRow = $this->db->query("SELECT * FROM `" . DB_PREFIX . "product_description` WHERE `product_id` = '" . $productId . "' AND `language_id` = '" . $srcLangId . "' LIMIT 1")->row;
		if (!$srcRow) {
			return ['error' => 'Source product description not found.'];
		}
		$srcName = html_entity_decode((string)$srcRow['name'], ENT_QUOTES, 'UTF-8');
		$srcDesc = html_entity_decode((string)$srcRow['description'], ENT_QUOTES, 'UTF-8');
		$srcMeta = html_entity_decode((string)$srcRow['meta_description'], ENT_QUOTES, 'UTF-8');

		$lang2 = strtolower(substr($targetCode, 0, 2));
		$llm = $this->translateViaLlm($targetCode, $srcName, $srcDesc, $srcMeta, $mode, $apiKey);
		if ($llm) {
			$trName = trim((string)$llm['name']);
			$trMeta = mb_substr(trim((string)($llm['meta_description'] ?? $srcMeta)), 0, 155);
			$trDesc = (string)($llm['description'] ?? $srcDesc);
			$used = $mode;
		} else {
			$glossName = $this->applyGlossaryHtml($srcName, $lang2);
			$trName = ($glossName !== $srcName) ? $glossName : ('[' . strtoupper($lang2) . '] ' . $srcName);
			$trMeta = mb_substr('[' . strtoupper($lang2) . '] ' . ($srcMeta !== '' ? $srcMeta : $srcName), 0, 155);
			$trDesc = $this->applyGlossaryHtml($srcDesc, $lang2);
			$used = 'local';
		}

		// Write to oc_product_description if target language_id is installed
		$tgtLang = $this->db->query("SELECT `language_id`, `code` FROM `" . DB_PREFIX . "language` WHERE `code` = '" . $this->db->escape($targetCode) . "' LIMIT 1")->row;
		$written = 0;
		if ($tgtLang && (int)$tgtLang['language_id'] !== $srcLangId) {
			$tid = (int)$tgtLang['language_id'];
			$this->db->query("REPLACE INTO `" . DB_PREFIX . "product_description` SET
				`product_id` = '" . $productId . "',
				`language_id` = '" . $tid . "',
				`name` = '" . $this->db->escape($trName) . "',
				`description` = '" . $this->db->escape($trDesc) . "',
				`tag` = '" . $this->db->escape((string)$srcRow['tag']) . "',
				`meta_title` = '" . $this->db->escape($trName) . "',
				`meta_description` = '" . $this->db->escape($trMeta) . "',
				`meta_keyword` = '" . $this->db->escape((string)$srcRow['meta_keyword']) . "'");
			$written = 1;
		}

		$srcLangCode = (string)$this->config->get('config_language');
		$this->db->query("INSERT INTO `" . DB_PREFIX . "aitranslate_log` SET
			`product_id` = '" . $productId . "',
			`source_lang` = '" . $this->db->escape($srcLangCode) . "',
			`target_lang` = '" . $this->db->escape($targetCode) . "',
			`source_name` = '" . $this->db->escape($srcName) . "',
			`translated_name` = '" . $this->db->escape($trName) . "',
			`translated_meta` = '" . $this->db->escape($trMeta) . "',
			`translated_html` = '" . $this->db->escape($trDesc) . "',
			`written_to_db` = '" . $written . "',
			`engine_mode` = '" . $this->db->escape($used) . "',
			`date_added` = NOW()");

		return ['success' => true, 'name' => $trName, 'written' => $written, 'mode' => $used];
	}

	public function batchTranslateMissing(string $targetCode, string $mode = 'local', string $apiKey = '', int $limit = 10): int {
		$rows = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `status` = '1' ORDER BY `product_id` ASC LIMIT " . max(1, $limit))->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			$res = $this->translateProduct((int)$r['product_id'], $targetCode, $mode, $apiKey);
			if (!empty($res['success'])) $cnt++;
		}
		return $cnt;
	}

	public function getLanguages(): array {
		return $this->db->query("SELECT `language_id`, `name`, `code`, `status` FROM `" . DB_PREFIX . "language` ORDER BY `sort_order` ASC")->rows;
	}

	public function getProductsList(): array {
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT p.product_id, pd.name FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1' ORDER BY pd.name ASC LIMIT 100")->rows;
	}

	public function getLogs(int $limit = 20): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aitranslate_log` ORDER BY `trans_id` DESC LIMIT " . max(1, $limit))->rows;
	}
}

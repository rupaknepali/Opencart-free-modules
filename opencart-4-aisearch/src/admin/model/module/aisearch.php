<?php
namespace Opencart\Admin\Model\Extension\Aisearch\Module;
/**
 * Admin Model for AISearch: catalog indexing, hybrid embeddings, and search logs.
 */
class Aisearch extends \Opencart\System\Engine\Model {
	private array $synonyms = [
		'notebook' => ['laptop', 'macbook', 'ultrabook'],
		'laptop'   => ['notebook', 'macbook', 'computer'],
		'cellphone'=> ['phone', 'iphone', 'smartphone', 'mobile'],
		'phone'    => ['iphone', 'smartphone', 'mobile'],
		'monitor'  => ['display', 'screen', 'cinema'],
		'tablet'   => ['ipad', 'tab', 'slate'],
		'camera'   => ['dslr', 'canon', 'nikon', 'lens'],
		'cheap'    => ['budget', 'affordable', 'value'],
		'portable' => ['lightweight', 'compact', 'travel']
	];

	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aisearch_index` (
			`product_id` int(11) NOT NULL,
			`name` varchar(255) NOT NULL,
			`model` varchar(64) NOT NULL DEFAULT '',
			`price_cache` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`stock_qty` int(11) NOT NULL DEFAULT '0',
			`doc_text` mediumtext NOT NULL,
			`tokens_json` mediumtext NOT NULL,
			`embedding_json` longtext NOT NULL,
			`date_synced` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aisearch_log` (
			`log_id` int(11) NOT NULL AUTO_INCREMENT,
			`query_text` varchar(255) NOT NULL,
			`parsed_filters` varchar(255) NOT NULL DEFAULT '',
			`result_count` int(11) NOT NULL DEFAULT '0',
			`engine_mode` varchar(32) NOT NULL DEFAULT 'local',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`log_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function tokenize(string $text): array {
		$lower = mb_strtolower($text);
		$words = preg_split('/[^a-z0-9]+/u', $lower, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$expanded = [];
		foreach ($words as $w) {
			if (strlen($w) < 2) {
				continue;
			}
			$expanded[] = $w;
			if (isset($this->synonyms[$w])) {
				foreach ($this->synonyms[$w] as $syn) {
					$expanded[] = $syn;
				}
			}
		}
		return array_values(array_unique($expanded));
	}

	private function fetchEmbedding(string $text, string $mode, string $apiKey): array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return [];
		}
		$input = mb_substr($text, 0, 2000);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/embeddings');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS     => json_encode(['model' => 'text-embedding-3-small', 'input' => $input]),
				CURLOPT_TIMEOUT        => 6
			]);
			$resp = curl_exec($ch);
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (!empty($d['data'][0]['embedding']) && is_array($d['data'][0]['embedding'])) {
					return $d['data'][0]['embedding'];
				}
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS     => json_encode(['content' => ['parts' => [['text' => $input]]]]),
				CURLOPT_TIMEOUT        => 6
			]);
			$resp = curl_exec($ch);
			$code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (!empty($d['embedding']['values']) && is_array($d['embedding']['values'])) {
					return $d['embedding']['values'];
				}
			}
		}
		return [];
	}

	public function indexProduct(int $productId, string $mode = 'local', string $apiKey = ''): bool {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$row = $this->db->query("SELECT p.product_id, p.model, p.price, p.quantity, p.status,
				pd.name, pd.description, pd.tag, m.name AS brand,
				(SELECT GROUP_CONCAT(cd.name SEPARATOR ', ')
				 FROM `" . DB_PREFIX . "product_to_category` ptc
				 LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = ptc.category_id AND cd.language_id = '" . $langId . "')
				 WHERE ptc.product_id = p.product_id) AS categories
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			LEFT JOIN `" . DB_PREFIX . "manufacturer` m ON (m.manufacturer_id = p.manufacturer_id)
			WHERE p.product_id = '" . $productId . "' LIMIT 1")->row;
		if (!$row || !(int)$row['status']) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "aisearch_index` WHERE `product_id` = '" . $productId . "'");
			return false;
		}
		$plainDesc = trim(preg_replace('/\s+/', ' ', html_entity_decode(strip_tags((string)$row['description']), ENT_QUOTES, 'UTF-8')));
		$docText = trim($row['name'] . ' | Model: ' . $row['model'] . ' | Brand: ' . ($row['brand'] ?? '') . ' | Categories: ' . ($row['categories'] ?? '') . ' | Tags: ' . ($row['tag'] ?? '') . ' | ' . mb_substr($plainDesc, 0, 800));
		$tokens = $this->tokenize($docText);
		$vec = $this->fetchEmbedding($docText, $mode, $apiKey);

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "aisearch_index` SET
			`product_id` = '" . (int)$row['product_id'] . "',
			`name` = '" . $this->db->escape((string)$row['name']) . "',
			`model` = '" . $this->db->escape((string)$row['model']) . "',
			`price_cache` = '" . (float)$row['price'] . "',
			`stock_qty` = '" . (int)$row['quantity'] . "',
			`doc_text` = '" . $this->db->escape($docText) . "',
			`tokens_json` = '" . $this->db->escape(json_encode($tokens)) . "',
			`embedding_json` = '" . $this->db->escape($vec ? json_encode($vec) : '[]') . "',
			`date_synced` = NOW()");
		return true;
	}

	public function rebuildIndex(string $mode = 'local', string $apiKey = ''): int {
		$this->ensureTables();
		$rows = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `status` = '1' ORDER BY `product_id` ASC")->rows;
		$cnt = 0;
		foreach ($rows as $r) {
			if ($this->indexProduct((int)$r['product_id'], $mode, $apiKey)) {
				$cnt++;
			}
		}
		return $cnt;
	}

	public function getSummary(): array {
		$this->ensureTables();
		$indexed = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "aisearch_index`")->row['cnt'] ?? 0);
		$vectors = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "aisearch_index` WHERE `embedding_json` != '[]' AND `embedding_json` != ''")->row['cnt'] ?? 0);
		$queries = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "aisearch_log`")->row['cnt'] ?? 0);
		return ['indexed' => $indexed, 'vectors' => $vectors, 'queries' => $queries];
	}

	public function getRecentLogs(int $limit = 20): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aisearch_log` ORDER BY `log_id` DESC LIMIT " . max(1, $limit))->rows;
	}
}

<?php
namespace Opencart\Admin\Model\Extension\Aisupportrag\Module;
/**
 * Admin DB model for Option A AI Support RAG: knowledge documents, overlapping chunks, embeddings, and logs.
 */
class Aisupportrag extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aisupportrag_doc` (
			`doc_id` int(11) NOT NULL AUTO_INCREMENT,
			`source_type` varchar(32) NOT NULL DEFAULT 'custom',
			`source_ref_id` int(11) NOT NULL DEFAULT '0',
			`title` varchar(255) NOT NULL,
			`url` varchar(512) NOT NULL DEFAULT '',
			`content` mediumtext NOT NULL,
			`chunk_count` int(11) NOT NULL DEFAULT '0',
			`date_synced` datetime NOT NULL,
			PRIMARY KEY (`doc_id`),
			KEY `src_ref` (`source_type`, `source_ref_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aisupportrag_chunk` (
			`chunk_id` int(11) NOT NULL AUTO_INCREMENT,
			`doc_id` int(11) NOT NULL,
			`title` varchar(255) NOT NULL,
			`url` varchar(512) NOT NULL DEFAULT '',
			`chunk_index` int(11) NOT NULL DEFAULT '0',
			`chunk_text` text NOT NULL,
			`embedding_json` longtext NOT NULL,
			PRIMARY KEY (`chunk_id`),
			KEY `doc_id` (`doc_id`),
			FULLTEXT KEY `ft_chunk` (`title`, `chunk_text`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aisupportrag_log` (
			`log_id` int(11) NOT NULL AUTO_INCREMENT,
			`session_id` varchar(64) NOT NULL DEFAULT '',
			`customer_id` int(11) NOT NULL DEFAULT '0',
			`provider` varchar(32) NOT NULL DEFAULT 'offline',
			`question` text NOT NULL,
			`answer` mediumtext NOT NULL,
			`sources_json` text NOT NULL,
			`order_lookup_id` int(11) NOT NULL DEFAULT '0',
			`escalated` tinyint(1) NOT NULL DEFAULT '0',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`log_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function splitChunks(string $text, int $maxChars = 650, int $overlap = 100): array {
		$decoded = html_entity_decode(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');
		$withBreaks = str_ireplace(['<br>', '<br/>', '<br />', '</p>', '</li>', '</h1>', '</h2>', '</h3>'], "\n", $decoded);
		$clean = strip_tags($withBreaks);
		$clean = preg_replace('/[ \t]+/', ' ', $clean);
		$clean = preg_replace('/\n{3,}/', "\n\n", trim((string)$clean));
		if ($clean === '') {
			return [];
		}
		if (mb_strlen($clean) <= $maxChars) {
			return [$clean];
		}

		$chunks = [];
		$len = mb_strlen($clean);
		$pos = 0;
		while ($pos < $len) {
			$slice = mb_substr($clean, $pos, $maxChars);
			if ($pos + $maxChars < $len) {
				$lastBreak = max((int)mb_strrpos($slice, "\n"), (int)mb_strrpos($slice, '. '));
				if ($lastBreak > (int)($maxChars * 0.45)) {
					$slice = mb_substr($slice, 0, $lastBreak + 1);
				}
			}
			$slice = trim($slice);
			if ($slice !== '') {
				$chunks[] = $slice;
			}
			$advance = max(1, mb_strlen($slice) - $overlap);
			$pos += $advance;
			if ($pos + $overlap >= $len && $pos < $len) {
				$tail = trim(mb_substr($clean, $pos));
				if ($tail !== '' && !in_array($tail, $chunks, true)) {
					$chunks[] = $tail;
				}
				break;
			}
		}
		return $chunks;
	}

	private function computeEmbedding(string $text): string {
		$embedMode = (string)$this->config->get('module_aisupportrag_embedding_mode');
		$apiKey = trim((string)$this->config->get('module_aisupportrag_api_key'));
		if ($embedMode === '' || $embedMode === 'none' || $apiKey === '' || !function_exists('curl_init')) {
			return '';
		}
		if ($embedMode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/embeddings');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS     => json_encode(['model' => 'text-embedding-3-small', 'input' => mb_substr($text, 0, 4000)]),
				CURLOPT_TIMEOUT        => 8
			]);
			$resp = curl_exec($ch);
			$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($resp && $http === 200) {
				$data = json_decode((string)$resp, true);
				if (!empty($data['data'][0]['embedding']) && is_array($data['data'][0]['embedding'])) {
					return json_encode($data['data'][0]['embedding']);
				}
			}
		} elseif ($embedMode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS     => json_encode(['content' => ['parts' => [['text' => mb_substr($text, 0, 4000)]]]]),
				CURLOPT_TIMEOUT        => 8
			]);
			$resp = curl_exec($ch);
			$http = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
			curl_close($ch);
			if ($resp && $http === 200) {
				$data = json_decode((string)$resp, true);
				if (!empty($data['embedding']['values']) && is_array($data['embedding']['values'])) {
					return json_encode($data['embedding']['values']);
				}
			}
		}
		return '';
	}

	public function upsertDocument(string $sourceType, int $sourceRefId, string $title, string $url, string $content): int {
		$this->ensureTables();
		if ($sourceRefId > 0) {
			$existing = $this->db->query("SELECT `doc_id` FROM `" . DB_PREFIX . "aisupportrag_doc` WHERE `source_type` = '" . $this->db->escape($sourceType) . "' AND `source_ref_id` = '" . $sourceRefId . "' LIMIT 1")->row;
		} else {
			$existing = null;
		}

		$chunks = $this->splitChunks($content);
		if (!$chunks) {
			return 0;
		}

		if ($existing) {
			$docId = (int)$existing['doc_id'];
			$this->db->query("UPDATE `" . DB_PREFIX . "aisupportrag_doc` SET
				`title` = '" . $this->db->escape($title) . "',
				`url` = '" . $this->db->escape($url) . "',
				`content` = '" . $this->db->escape($content) . "',
				`chunk_count` = '" . count($chunks) . "',
				`date_synced` = NOW()
				WHERE `doc_id` = '" . $docId . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "aisupportrag_chunk` WHERE `doc_id` = '" . $docId . "'");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aisupportrag_doc` SET
				`source_type` = '" . $this->db->escape($sourceType) . "',
				`source_ref_id` = '" . $sourceRefId . "',
				`title` = '" . $this->db->escape($title) . "',
				`url` = '" . $this->db->escape($url) . "',
				`content` = '" . $this->db->escape($content) . "',
				`chunk_count` = '" . count($chunks) . "',
				`date_synced` = NOW()");
			$docId = $this->db->getLastId();
		}

		foreach ($chunks as $idx => $chunkText) {
			$embed = $this->computeEmbedding($title . "\n" . $chunkText);
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aisupportrag_chunk` SET
				`doc_id` = '" . $docId . "',
				`title` = '" . $this->db->escape($title) . "',
				`url` = '" . $this->db->escape($url) . "',
				`chunk_index` = '" . (int)$idx . "',
				`chunk_text` = '" . $this->db->escape($chunkText) . "',
				`embedding_json` = '" . $this->db->escape($embed) . "'");
		}
		return count($chunks);
	}

	public function syncStoreCatalogAndPages(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$docs = 0;
		$chunks = 0;

		$infos = $this->db->query("SELECT i.information_id, id.title, id.description
			FROM `" . DB_PREFIX . "information` i
			INNER JOIN `" . DB_PREFIX . "information_description` id ON (id.information_id = i.information_id AND id.language_id = '" . $langId . "')
			WHERE i.status = '1'")->rows;

		foreach ($infos as $inf) {
			$url = 'index.php?route=information/information&information_id=' . (int)$inf['information_id'];
			$c = $this->upsertDocument('information', (int)$inf['information_id'], (string)$inf['title'], $url, (string)$inf['description']);
			if ($c > 0) {
				$docs++;
				$chunks += $c;
			}
		}

		$prods = $this->db->query("SELECT p.product_id, p.model, p.price, pd.name, pd.description
			FROM `" . DB_PREFIX . "product` p
			INNER JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.status = '1'
			ORDER BY p.product_id ASC LIMIT 100")->rows;

		foreach ($prods as $pr) {
			$url = 'index.php?route=product/product&product_id=' . (int)$pr['product_id'];
			$body = 'Product: ' . $pr['name'] . ' (Model: ' . $pr['model'] . ', Base Price: ' . number_format((float)$pr['price'], 2) . ")\n" . (string)$pr['description'];
			$c = $this->upsertDocument('product', (int)$pr['product_id'], (string)$pr['name'], $url, $body);
			if ($c > 0) {
				$docs++;
				$chunks += $c;
			}
		}

		return ['docs' => $docs, 'chunks' => $chunks];
	}

	public function getSummary(): array {
		$this->ensureTables();
		$d = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aisupportrag_doc`")->row['c'] ?? 0);
		$k = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aisupportrag_chunk`")->row['c'] ?? 0);
		$l = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aisupportrag_log`")->row['c'] ?? 0);
		return ['docs' => $d, 'chunks' => $k, 'logs' => $l];
	}

	public function getDocs(int $limit = 100): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aisupportrag_doc` ORDER BY `doc_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	public function getLogs(int $limit = 50): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aisupportrag_log` ORDER BY `log_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	public function deleteDoc(int $docId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "aisupportrag_chunk` WHERE `doc_id` = '" . $docId . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "aisupportrag_doc` WHERE `doc_id` = '" . $docId . "'");
	}
}

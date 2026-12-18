<?php
namespace Opencart\Catalog\Model\Extension\Aisearch\Module;
/**
 * Catalog Semantic & Hybrid Search Engine: intent parser, synonym/trigram + vector RRF scorer.
 */
class Aisearch extends \Opencart\System\Engine\Model {
	private array $synonyms = [
		'notebook'   => ['laptop', 'macbook', 'ultrabook'],
		'laptop'     => ['notebook', 'macbook', 'computer'],
		'cellphone'  => ['phone', 'iphone', 'smartphone', 'mobile'],
		'phone'      => ['iphone', 'smartphone', 'mobile'],
		'smartphone' => ['phone', 'iphone', 'mobile'],
		'monitor'    => ['display', 'screen', 'cinema'],
		'tablet'     => ['ipad', 'tab', 'slate'],
		'camera'     => ['dslr', 'canon', 'nikon', 'lens'],
		'cheap'      => ['budget', 'affordable', 'value'],
		'affordable' => ['budget', 'cheap', 'value'],
		'portable'   => ['lightweight', 'compact', 'travel'],
		'audio'      => ['ipod', 'mp3', 'music', 'player']
	];

	private array $stopwords = [
		'a', 'an', 'and', 'are', 'under', 'below', 'less', 'than', 'over', 'above', 'more',
		'with', 'for', 'the', 'that', 'this', 'best', 'good', 'me', 'find', 'show', 'in', 'stock'
	];

	public function parseIntent(string $q): array {
		$minPrice = null;
		$maxPrice = null;
		$inStock = (bool)preg_match('/\bin\s*stock\b/i', $q);
		if (preg_match('/(?:under|below|less\s+than|max|<)\s*\$?\s*(\d+(?:\.\d+)?)/i', $q, $m)) {
			$maxPrice = (float)$m[1];
		}
		if (preg_match('/(?:over|above|more\s+than|min|>)\s*\$?\s*(\d+(?:\.\d+)?)/i', $q, $m)) {
			$minPrice = (float)$m[1];
		}
		$clean = preg_replace('/(?:under|below|less\s+than|max|over|above|more\s+than|min|<|>)\s*\$?\s*\d+(?:\.\d+)?/i', ' ', $q);
		$words = preg_split('/[^a-z0-9]+/u', mb_strtolower((string)$clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
		$terms = [];
		foreach ($words as $w) {
			if (strlen($w) >= 2 && !in_array($w, $this->stopwords, true)) {
				$terms[] = $w;
			}
		}
		return [
			'terms'     => array_values(array_unique($terms)),
			'min_price' => $minPrice,
			'max_price' => $maxPrice,
			'in_stock'  => $inStock
		];
	}

	private function cosine(array $a, array $b): float {
		if (!$a || count($a) !== count($b)) {
			return 0.0;
		}
		$dot = 0.0; $na = 0.0; $nb = 0.0;
		foreach ($a as $i => $va) {
			$vb = $b[$i];
			$dot += $va * $vb;
			$na += $va * $va;
			$nb += $vb * $vb;
		}
		return ($na > 0 && $nb > 0) ? ($dot / (sqrt($na) * sqrt($nb))) : 0.0;
	}

	private function fetchQueryEmbedding(string $text, string $mode, string $apiKey): array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return [];
		}
		$input = mb_substr($text, 0, 1000);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/embeddings');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true,
				CURLOPT_POST           => true,
				CURLOPT_HTTPHEADER     => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS     => json_encode(['model' => 'text-embedding-3-small', 'input' => $input]),
				CURLOPT_TIMEOUT        => 5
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
				CURLOPT_TIMEOUT        => 5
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

	public function semanticSearch(string $queryText, int $limit = 8, bool $logSearch = true): array {
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aisearch_index'")->row;
		if (!$tbl) {
			return ['filters' => '', 'results' => []];
		}
		$intent = $this->parseIntent($queryText);
		$rows = $this->db->query("SELECT idx.*, p.image, p.tax_class_id
			FROM `" . DB_PREFIX . "aisearch_index` idx
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = idx.product_id AND p.status = '1')
			ORDER BY idx.product_id ASC")->rows;

		$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
		$apiKey = (string)$this->config->get('module_aisearch_api_key');
		$qVec = $this->fetchQueryEmbedding($queryText, $mode, $apiKey);

		$expandedGroups = [];
		foreach ($intent['terms'] as $t) {
			$g = [$t];
			if (isset($this->synonyms[$t])) {
				$g = array_merge($g, $this->synonyms[$t]);
			}
			$expandedGroups[] = $g;
		}

		$scored = [];
		foreach ($rows as $r) {
			$price = (float)$r['price_cache'];
			$qty = (int)$r['stock_qty'];
			if ($intent['max_price'] !== null && $price > $intent['max_price']) {
				continue;
			}
			if ($intent['min_price'] !== null && $price < $intent['min_price']) {
				continue;
			}
			if ($intent['in_stock'] && $qty <= 0) {
				continue;
			}

			$docLower = mb_strtolower((string)$r['doc_text']);
			$nameLower = mb_strtolower((string)$r['name']);
			$tokens = json_decode((string)$r['tokens_json'], true) ?: [];
			$lexScore = 0.0;
			$matchedTerms = 0;

			foreach ($expandedGroups as $grp) {
				$bestGrp = 0.0;
				foreach ($grp as $idx => $variant) {
					$weight = ($idx === 0) ? 1.0 : 0.85;
					if (str_contains($nameLower, $variant)) {
						$bestGrp = max($bestGrp, 1.4 * $weight);
					} elseif (in_array($variant, $tokens, true) || str_contains($docLower, $variant)) {
						$bestGrp = max($bestGrp, 0.9 * $weight);
					}
				}
				if ($bestGrp > 0) {
					$matchedTerms++;
					$lexScore += $bestGrp;
				}
			}
			if ($expandedGroups) {
				$lexScore = $lexScore / count($expandedGroups);
			} else {
				// Pure price/stock filter query e.g. "under $600"
				$lexScore = 0.5;
			}

			$vecScore = 0.0;
			if ($qVec) {
				$pVec = json_decode((string)$r['embedding_json'], true) ?: [];
				$vecScore = max(0.0, $this->cosine($qVec, $pVec));
			}

			$final = $qVec ? (0.45 * min(1.0, $lexScore) + 0.55 * $vecScore) : $lexScore;
			if ($final <= 0.15) {
				continue;
			}
			if ($qty > 0) {
				$final += 0.05;
			}
			$scored[] = [
				'product_id' => (int)$r['product_id'],
				'name'       => (string)$r['name'],
				'model'      => (string)$r['model'],
				'price'      => $price,
				'stock_qty'  => $qty,
				'image'      => (string)$r['image'],
				'score'      => round(min(0.99, $final), 2)
			];
		}

		usort($scored, static fn($a, $b) => $b['score'] <=> $a['score']);
		$results = array_slice($scored, 0, max(1, $limit));

		$filterParts = [];
		if ($intent['min_price'] !== null) {
			$filterParts[] = 'price>=$' . $intent['min_price'];
		}
		if ($intent['max_price'] !== null) {
			$filterParts[] = 'price<=$' . $intent['max_price'];
		}
		if ($intent['in_stock']) {
			$filterParts[] = 'in_stock=1';
		}
		$filterStr = implode(' ', $filterParts);

		if ($logSearch && trim($queryText) !== '') {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aisearch_log` SET
				`query_text` = '" . $this->db->escape(mb_substr(trim($queryText), 0, 250)) . "',
				`parsed_filters` = '" . $this->db->escape($filterStr) . "',
				`result_count` = '" . count($results) . "',
				`engine_mode` = '" . $this->db->escape($qVec ? $mode : 'local') . "',
				`date_added` = NOW()");
		}

		return ['filters' => $filterStr, 'results' => $results];
	}
}

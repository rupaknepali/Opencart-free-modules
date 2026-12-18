<?php
class ModelExtensionModuleAisearch extends Model {
	private $synonyms = array(
		'notebook'   => array('laptop', 'macbook', 'ultrabook'),
		'laptop'     => array('notebook', 'macbook', 'computer'),
		'cellphone'  => array('phone', 'iphone', 'smartphone', 'mobile'),
		'phone'      => array('iphone', 'smartphone', 'mobile'),
		'smartphone' => array('phone', 'iphone', 'mobile'),
		'monitor'    => array('display', 'screen', 'cinema'),
		'tablet'     => array('ipad', 'tab', 'slate'),
		'camera'     => array('dslr', 'canon', 'nikon', 'lens'),
		'cheap'      => array('budget', 'affordable', 'value'),
		'affordable' => array('budget', 'cheap', 'value'),
		'portable'   => array('lightweight', 'compact', 'travel'),
		'audio'      => array('ipod', 'mp3', 'music', 'player')
	);

	private $stopwords = array(
		'a', 'an', 'and', 'are', 'under', 'below', 'less', 'than', 'over', 'above', 'more',
		'with', 'for', 'the', 'that', 'this', 'best', 'good', 'me', 'find', 'show', 'in', 'stock'
	);

	public function parseIntent($q) {
		$minPrice = null; $maxPrice = null;
		$inStock = (bool)preg_match('/\bin\s*stock\b/i', $q);
		if (preg_match('/(?:under|below|less\s+than|max|<)\s*\$?\s*(\d+(?:\.\d+)?)/i', $q, $m)) $maxPrice = (float)$m[1];
		if (preg_match('/(?:over|above|more\s+than|min|>)\s*\$?\s*(\d+(?:\.\d+)?)/i', $q, $m)) $minPrice = (float)$m[1];
		$clean = preg_replace('/(?:under|below|less\s+than|max|over|above|more\s+than|min|<|>)\s*\$?\s*\d+(?:\.\d+)?/i', ' ', $q);
		$words = preg_split('/[^a-z0-9]+/u', mb_strtolower((string)$clean), -1, PREG_SPLIT_NO_EMPTY);
		if (!$words) $words = array();
		$terms = array();
		foreach ($words as $w) {
			if (strlen($w) >= 2 && !in_array($w, $this->stopwords, true)) $terms[] = $w;
		}
		return array('terms' => array_values(array_unique($terms)), 'min_price' => $minPrice, 'max_price' => $maxPrice, 'in_stock' => $inStock);
	}

	private function cosine($a, $b) {
		if (!$a || count($a) !== count($b)) return 0.0;
		$dot = 0.0; $na = 0.0; $nb = 0.0;
		foreach ($a as $i => $va) { $vb = $b[$i]; $dot += $va * $vb; $na += $va * $va; $nb += $vb * $vb; }
		return ($na > 0 && $nb > 0) ? ($dot / (sqrt($na) * sqrt($nb))) : 0.0;
	}

	private function fetchQueryEmbedding($text, $mode, $apiKey) {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) return array();
		$input = mb_substr($text, 0, 1000);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/embeddings');
			curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => array('Content-Type: application/json', 'Authorization: Bearer ' . $apiKey), CURLOPT_POSTFIELDS => json_encode(array('model' => 'text-embedding-3-small', 'input' => $input)), CURLOPT_TIMEOUT => 5));
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) { $d = json_decode((string)$resp, true); if (!empty($d['data'][0]['embedding'])) return $d['data'][0]['embedding']; }
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, array(CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true, CURLOPT_HTTPHEADER => array('Content-Type: application/json'), CURLOPT_POSTFIELDS => json_encode(array('content' => array('parts' => array(array('text' => $input))))), CURLOPT_TIMEOUT => 5));
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) { $d = json_decode((string)$resp, true); if (!empty($d['embedding']['values'])) return $d['embedding']['values']; }
		}
		return array();
	}

	public function semanticSearch($queryText, $limit = 8, $logSearch = true) {
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aisearch_index'")->row;
		if (!$tbl) return array('filters' => '', 'results' => array());
		$intent = $this->parseIntent($queryText);
		$rows = $this->db->query("SELECT idx.*, p.image, p.tax_class_id
			FROM `" . DB_PREFIX . "aisearch_index` idx
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = idx.product_id AND p.status = '1')
			ORDER BY idx.product_id ASC")->rows;

		$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
		$apiKey = (string)$this->config->get('module_aisearch_api_key');
		$qVec = $this->fetchQueryEmbedding($queryText, $mode, $apiKey);

		$expandedGroups = array();
		foreach ($intent['terms'] as $t) {
			$g = array($t);
			if (isset($this->synonyms[$t])) $g = array_merge($g, $this->synonyms[$t]);
			$expandedGroups[] = $g;
		}

		$scored = array();
		foreach ($rows as $r) {
			$price = (float)$r['price_cache'];
			$qty = (int)$r['stock_qty'];
			if ($intent['max_price'] !== null && $price > $intent['max_price']) continue;
			if ($intent['min_price'] !== null && $price < $intent['min_price']) continue;
			if ($intent['in_stock'] && $qty <= 0) continue;

			$docLower = mb_strtolower((string)$r['doc_text']);
			$nameLower = mb_strtolower((string)$r['name']);
			$tokens = json_decode((string)$r['tokens_json'], true) ?: array();
			$lexScore = 0.0;
			foreach ($expandedGroups as $grp) {
				$bestGrp = 0.0;
				foreach ($grp as $idx => $variant) {
					$weight = ($idx === 0) ? 1.0 : 0.85;
					if (strpos($nameLower, $variant) !== false) $bestGrp = max($bestGrp, 1.4 * $weight);
					elseif (in_array($variant, $tokens, true) || strpos($docLower, $variant) !== false) $bestGrp = max($bestGrp, 0.9 * $weight);
				}
				if ($bestGrp > 0) $lexScore += $bestGrp;
			}
			$lexScore = $expandedGroups ? ($lexScore / count($expandedGroups)) : 0.5;
			$vecScore = $qVec ? max(0.0, $this->cosine($qVec, json_decode((string)$r['embedding_json'], true) ?: array())) : 0.0;
			$final = $qVec ? (0.45 * min(1.0, $lexScore) + 0.55 * $vecScore) : $lexScore;
			if ($final <= 0.15) continue;
			if ($qty > 0) $final += 0.05;
			$scored[] = array('product_id' => (int)$r['product_id'], 'name' => (string)$r['name'], 'model' => (string)$r['model'], 'price' => $price, 'stock_qty' => $qty, 'image' => (string)$r['image'], 'score' => round(min(0.99, $final), 2));
		}

		usort($scored, function($a, $b) { return $b['score'] <=> $a['score']; });
		$results = array_slice($scored, 0, max(1, (int)$limit));
		$filterParts = array();
		if ($intent['min_price'] !== null) $filterParts[] = 'price>=$' . $intent['min_price'];
		if ($intent['max_price'] !== null) $filterParts[] = 'price<=$' . $intent['max_price'];
		if ($intent['in_stock']) $filterParts[] = 'in_stock=1';
		$filterStr = implode(' ', $filterParts);

		if ($logSearch && trim($queryText) !== '') {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aisearch_log` SET `query_text` = '" . $this->db->escape(mb_substr(trim($queryText), 0, 250)) . "', `parsed_filters` = '" . $this->db->escape($filterStr) . "', `result_count` = '" . count($results) . "', `engine_mode` = '" . $this->db->escape($qVec ? $mode : 'local') . "', `date_added` = NOW()");
		}
		return array('filters' => $filterStr, 'results' => $results);
	}
}

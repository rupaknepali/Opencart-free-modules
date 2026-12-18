<?php
namespace Opencart\Admin\Model\Extension\Airecommend\Module;
/**
 * Admin Model for AIRecommend: builds co-purchase affinity + vector/attribute cosine pairs into oc_airecommend_pair.
 */
class Airecommend extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "airecommend_pair` (
			`product_id` int(11) NOT NULL,
			`rec_product_id` int(11) NOT NULL,
			`score` decimal(8,4) NOT NULL DEFAULT '0.0000',
			`copurchase_cnt` int(11) NOT NULL DEFAULT '0',
			`source` varchar(32) NOT NULL DEFAULT 'hybrid',
			`reason` varchar(128) NOT NULL DEFAULT '',
			`date_updated` datetime NOT NULL,
			PRIMARY KEY (`product_id`, `rec_product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function cosine(array $a, array $b): float {
		if (!$a || !$b) {
			return 0.0;
		}
		if (array_is_list($a)) {
			if (count($a) !== count($b)) {
				return 0.0;
			}
			$dot = 0.0; $na = 0.0; $nb = 0.0;
			foreach ($a as $i => $va) {
				$vb = $b[$i];
				$dot += $va * $vb; $na += $va * $va; $nb += $vb * $vb;
			}
			return ($na > 0 && $nb > 0) ? ($dot / (sqrt($na) * sqrt($nb))) : 0.0;
		}
		$dot = 0.0; $na = 0.0; $nb = 0.0;
		foreach ($a as $k => $va) {
			$na += $va * $va;
			if (isset($b[$k])) {
				$dot += $va * $b[$k];
			}
		}
		foreach ($b as $vb) {
			$nb += $vb * $vb;
		}
		return ($na > 0 && $nb > 0) ? ($dot / (sqrt($na) * sqrt($nb))) : 0.0;
	}

	private function sparseFeatures(array $p): array {
		$vec = [];
		$text = mb_strtolower($p['name'] . ' ' . strip_tags(html_entity_decode((string)$p['description'], ENT_QUOTES, 'UTF-8')) . ' ' . $p['categories']);
		$words = preg_split('/[^a-z0-9]+/u', $text, -1, PREG_SPLIT_NO_EMPTY) ?: [];
		foreach ($words as $w) {
			if (strlen($w) >= 3) {
				$vec['w_' . $w] = ($vec['w_' . $w] ?? 0.0) + 1.0;
			}
		}
		foreach (explode(',', (string)$p['cat_ids']) as $cid) {
			if ($cid !== '') {
				$vec['c_' . trim($cid)] = 3.5;
			}
		}
		if ((int)$p['manufacturer_id'] > 0) {
			$vec['m_' . (int)$p['manufacturer_id']] = 2.0;
		}
		return $vec;
	}

	private function fetchDenseEmbedding(string $text, string $mode, string $apiKey): array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return [];
		}
		$input = mb_substr($text, 0, 1500);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/embeddings');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'text-embedding-3-small', 'input' => $input]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (!empty($d['data'][0]['embedding'])) return $d['data'][0]['embedding'];
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/text-embedding-004:embedContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['content' => ['parts' => [['text' => $input]]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				if (!empty($d['embedding']['values'])) return $d['embedding']['values'];
			}
		}
		return [];
	}

	public function rebuildMatrix(string $mode = 'local', string $apiKey = '', float $coWeight = 0.6, int $topN = 4): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$products = $this->db->query("SELECT p.product_id, p.manufacturer_id, p.price, p.quantity, pd.name, pd.description,
				(SELECT GROUP_CONCAT(ptc.category_id) FROM `" . DB_PREFIX . "product_to_category` ptc WHERE ptc.product_id = p.product_id) AS cat_ids,
				(SELECT GROUP_CONCAT(cd.name SEPARATOR ', ') FROM `" . DB_PREFIX . "product_to_category` ptc2
				 LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.category_id = ptc2.category_id AND cd.language_id = '" . $langId . "')
				 WHERE ptc2.product_id = p.product_id) AS categories
			FROM `" . DB_PREFIX . "product` p
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "')
			WHERE p.status = '1'")->rows;

		$vecs = [];
		$byId = [];
		foreach ($products as $p) {
			$pid = (int)$p['product_id'];
			$byId[$pid] = $p;
			$dense = $this->fetchDenseEmbedding($p['name'] . ' ' . ($p['categories'] ?? '') . ' ' . strip_tags((string)$p['description']), $mode, $apiKey);
			$vecs[$pid] = $dense ?: $this->sparseFeatures($p);
		}

		// Co-purchase pairs from order_product
		$coRows = $this->db->query("SELECT a.product_id AS p1, b.product_id AS p2, COUNT(DISTINCT a.order_id) AS pair_cnt
			FROM `" . DB_PREFIX . "order_product` a
			INNER JOIN `" . DB_PREFIX . "order_product` b ON (a.order_id = b.order_id AND a.product_id <> b.product_id)
			INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = a.order_id AND o.order_status_id > '0')
			GROUP BY a.product_id, b.product_id")->rows;
		$coMap = [];
		$maxCo = 1;
		foreach ($coRows as $c) {
			$cnt = (int)$c['pair_cnt'];
			$coMap[(int)$c['p1']][(int)$c['p2']] = $cnt;
			if ($cnt > $maxCo) {
				$maxCo = $cnt;
			}
		}

		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "airecommend_pair`");
		$pairCount = 0;
		$simWeight = max(0.0, 1.0 - $coWeight);
		foreach ($byId as $pid => $p) {
			$candidates = [];
			foreach ($byId as $oid => $op) {
				if ($pid === $oid) {
					continue;
				}
				$sim = max(0.0, $this->cosine($vecs[$pid], $vecs[$oid]));
				$coCnt = (int)($coMap[$pid][$oid] ?? 0);
				$coNorm = $coCnt > 0 ? min(1.0, $coCnt / $maxCo) : 0.0;
				$score = ($coWeight * $coNorm) + ($simWeight * $sim);
				if ($score <= 0.02) {
					continue;
				}
				$src = ($coCnt > 0 && $sim > 0.1) ? 'hybrid' : ($coCnt > 0 ? 'copurchase' : ($mode !== 'local' ? 'vector' : 'similarity'));
				$reason = $coCnt > 0 ? "Bought together ({$coCnt}x)" : 'Similar category & specs';
				$candidates[] = [
					'rec_id' => $oid,
					'score'  => round($score, 4),
					'co'     => $coCnt,
					'source' => $src,
					'reason' => $reason
				];
			}
			usort($candidates, static fn($a, $b) => $b['score'] <=> $a['score']);
			foreach (array_slice($candidates, 0, max(1, $topN)) as $cand) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "airecommend_pair` SET
					`product_id` = '" . $pid . "',
					`rec_product_id` = '" . (int)$cand['rec_id'] . "',
					`score` = '" . (float)$cand['score'] . "',
					`copurchase_cnt` = '" . (int)$cand['co'] . "',
					`source` = '" . $this->db->escape($cand['source']) . "',
					`reason` = '" . $this->db->escape($cand['reason']) . "',
					`date_updated` = NOW()");
				$pairCount++;
			}
		}
		return ['products' => count($byId), 'pairs' => $pairCount, 'copurchase_edges' => count($coRows)];
	}

	public function getSummary(): array {
		$this->ensureTables();
		$pairs = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "airecommend_pair`")->row['cnt'] ?? 0);
		$co = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "airecommend_pair` WHERE `copurchase_cnt` > 0")->row['cnt'] ?? 0);
		return ['pairs' => $pairs, 'copurchase' => $co];
	}

	public function getTopPairs(int $limit = 25): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT ap.*, pd1.name AS product_name, pd2.name AS rec_name
			FROM `" . DB_PREFIX . "airecommend_pair` ap
			LEFT JOIN `" . DB_PREFIX . "product_description` pd1 ON (pd1.product_id = ap.product_id AND pd1.language_id = '" . $langId . "')
			LEFT JOIN `" . DB_PREFIX . "product_description` pd2 ON (pd2.product_id = ap.rec_product_id AND pd2.language_id = '" . $langId . "')
			ORDER BY ap.copurchase_cnt DESC, ap.score DESC LIMIT " . max(1, $limit))->rows;
	}
}

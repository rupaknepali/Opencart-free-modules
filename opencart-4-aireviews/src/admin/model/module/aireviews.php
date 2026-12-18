<?php
namespace Opencart\Admin\Model\Extension\Aireviews\Module;
/**
 * Admin Model for AIReviews: summarizes product reviews (OpenAI/Gemini/Local), extracts Pros/Cons & detects spam.
 */
class Aireviews extends \Opencart\System\Engine\Model {
	private array $posWords = ['great', 'excellent', 'fast', 'love', 'awesome', 'solid', 'clean', 'smooth', 'crisp', 'reliable', 'recommend', 'worth', 'amazing', 'happy', 'bright', 'quiet', 'best'];
	private array $negWords = ['slow', 'broken', 'bad', 'poor', 'cheap', 'heavy', 'loud', 'hot', 'weak', 'disappointed', 'issue', 'problem', 'delay', 'damaged', 'terrible', 'return'];

	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aireviews_summary` (
			`product_id` int(11) NOT NULL,
			`review_count` int(11) NOT NULL DEFAULT '0',
			`avg_rating` decimal(3,2) NOT NULL DEFAULT '0.00',
			`sentiment_pct` int(11) NOT NULL DEFAULT '0',
			`pros_text` varchar(255) NOT NULL DEFAULT '',
			`cons_text` varchar(255) NOT NULL DEFAULT '',
			`summary_text` text NOT NULL,
			`engine_mode` varchar(32) NOT NULL DEFAULT 'local',
			`date_updated` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function callLlmSummary(string $prodName, array $texts, string $mode, string $apiKey): ?array {
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return null;
		}
		$joined = mb_substr(implode("\n- ", $texts), 0, 2500);
		$prompt = "Summarize customer reviews for '{$prodName}' as strict JSON {\"pros\":\"...\",\"cons\":\"...\",\"summary\":\"...\",\"sentiment_pct\":85}. Reviews:\n- {$joined}";
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]], 'temperature' => 0.2]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$raw = (string)($d['choices'][0]['message']['content'] ?? '');
				if (preg_match('/\{.*\}/s', $raw, $m)) {
					$j = json_decode($m[0], true);
					if (is_array($j) && !empty($j['summary'])) return $j;
				}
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
				if (preg_match('/\{.*\}/s', $raw, $m)) {
					$j = json_decode($m[0], true);
					if (is_array($j) && !empty($j['summary'])) return $j;
				}
			}
		}
		return null;
	}

	public function summarizeAll(string $mode = 'local', string $apiKey = ''): int {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$groups = $this->db->query("SELECT r.product_id, pd.name, COUNT(*) AS cnt, AVG(r.rating) AS avg_rat
			FROM `" . DB_PREFIX . "review` r
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = r.product_id AND pd.language_id = '" . $langId . "')
			WHERE r.status = '1'
			GROUP BY r.product_id")->rows;

		$done = 0;
		foreach ($groups as $g) {
			$pid = (int)$g['product_id'];
			$revs = $this->db->query("SELECT `text`, `rating` FROM `" . DB_PREFIX . "review` WHERE `product_id` = '" . $pid . "' AND `status` = '1' ORDER BY `date_added` DESC LIMIT 25")->rows;
			$texts = [];
			$posHits = []; $negHits = [];
			foreach ($revs as $rv) {
				$clean = trim(strip_tags(html_entity_decode((string)$rv['text'], ENT_QUOTES, 'UTF-8')));
				$texts[] = $clean;
				$words = preg_split('/[^a-z]+/', mb_strtolower($clean), -1, PREG_SPLIT_NO_EMPTY) ?: [];
				foreach ($words as $w) {
					if (in_array($w, $this->posWords, true)) $posHits[$w] = ($posHits[$w] ?? 0) + 1;
					if (in_array($w, $this->negWords, true)) $negHits[$w] = ($negHits[$w] ?? 0) + 1;
				}
			}
			arsort($posHits); arsort($negHits);
			$llm = $this->callLlmSummary((string)($g['name'] ?? 'Product'), $texts, $mode, $apiKey);
			$avgRat = round((float)$g['avg_rat'], 2);

			if ($llm) {
				$pros = mb_substr((string)($llm['pros'] ?? 'Verified buyer satisfaction'), 0, 240);
				$cons = mb_substr((string)($llm['cons'] ?? 'No major drawbacks noted'), 0, 240);
				$summary = (string)$llm['summary'];
				$sent = max(0, min(100, (int)($llm['sentiment_pct'] ?? ($avgRat * 20))));
				$usedMode = $mode;
			} else {
				$pros = $posHits ? implode(', ', array_slice(array_keys($posHits), 0, 4)) : ($avgRat >= 3.5 ? 'Reliable everyday build & performance' : 'Competitive entry value');
				$cons = $negHits ? implode(', ', array_slice(array_keys($negHits), 0, 3)) : 'Minimal negative feedback reported';
				$cnt = (int)$g['cnt'];
				$sent = max(10, min(100, (int)round(($avgRat / 5.0) * 85 + (count($posHits) >= count($negHits) ? 12 : -5))));
				$summary = "Across {$cnt} verified review(s) averaging {$avgRat}/5, buyers highlight {$pros}. Watchpoints noted: {$cons}.";
				$usedMode = 'local';
			}

			$this->db->query("REPLACE INTO `" . DB_PREFIX . "aireviews_summary` SET
				`product_id` = '" . $pid . "',
				`review_count` = '" . (int)$g['cnt'] . "',
				`avg_rating` = '" . $avgRat . "',
				`sentiment_pct` = '" . $sent . "',
				`pros_text` = '" . $this->db->escape($pros) . "',
				`cons_text` = '" . $this->db->escape($cons) . "',
				`summary_text` = '" . $this->db->escape($summary) . "',
				`engine_mode` = '" . $this->db->escape($usedMode) . "',
				`date_updated` = NOW()");
			$done++;
		}
		return $done;
	}

	public function getSummaries(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT s.*, pd.name
			FROM `" . DB_PREFIX . "aireviews_summary` s
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = s.product_id AND pd.language_id = '" . $langId . "')
			ORDER BY s.review_count DESC, s.sentiment_pct DESC")->rows;
	}

	public function getSpamAudit(int $limit = 15): array {
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT r.review_id, r.product_id, r.author, r.rating, r.text, r.status, pd.name
			FROM `" . DB_PREFIX . "review` r
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = r.product_id AND pd.language_id = '" . $langId . "')
			ORDER BY r.review_id DESC LIMIT " . max(1, $limit))->rows;
		foreach ($rows as &$r) {
			$t = html_entity_decode((string)$r['text'], ENT_QUOTES, 'UTF-8');
			$flags = [];
			if (preg_match('/https?:\/\/|www\./i', $t)) $flags[] = 'URL Link';
			if (mb_strlen($t) > 15 && $t === mb_strtoupper($t)) $flags[] = 'ALL CAPS';
			if (mb_strlen(trim($t)) < 15) $flags[] = 'Very Short';
			$r['risk_flags'] = $flags ? implode(', ', $flags) : 'Clean';
		}
		return $rows;
	}
}

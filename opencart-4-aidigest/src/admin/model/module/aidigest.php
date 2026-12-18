<?php
namespace Opencart\Admin\Model\Extension\Aidigest\Module;
/**
 * Admin Model for AIDigest: cross-store metrics aggregation & morning executive briefing generator.
 */
class Aidigest extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aidigest_brief` (
			`brief_id` int(11) NOT NULL AUTO_INCREMENT,
			`brief_date` date NOT NULL,
			`orders_24h` int(11) NOT NULL DEFAULT '0',
			`revenue_24h` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`avg_daily_rev_30d` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`pending_orders` int(11) NOT NULL DEFAULT '0',
			`low_stock_count` int(11) NOT NULL DEFAULT '0',
			`high_risk_orders` int(11) NOT NULL DEFAULT '0',
			`zero_hit_queries` int(11) NOT NULL DEFAULT '0',
			`summary_html` text NOT NULL,
			`ai_narrative` text NOT NULL,
			`date_generated` datetime NOT NULL,
			PRIMARY KEY (`brief_id`),
			KEY `idx_date` (`brief_date`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function tableExists(string $suffix): bool {
		return (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . $this->db->escape($suffix) . "'")->row;
	}

	private function colExists(string $suffix, string $col): bool {
		return $this->tableExists($suffix) && (bool)$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . $this->db->escape($suffix) . "` LIKE '" . $this->db->escape($col) . "'")->row;
	}

	private function synthesizeNarrative(array $m, string $mode, string $apiKey): string {
		$fallback = sprintf(
			'24h snapshot: %d order(s) totaling %s (30d daily avg %s). %d pending fulfillment order(s), %d low-stock SKU(s) <= 5 qty, %d high-risk fraud flag(s), and %d 0-hit search gap(s). Priority: %s',
			$m['orders_24h'], $m['rev_24h_fmt'], $m['avg_30d_fmt'], $m['pending_orders'],
			$m['low_stock_count'], $m['high_risk_orders'], $m['zero_hit_queries'],
			$m['top_priority']
		);
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return $fallback;
		}
		$prompt = 'Write a crisp 2-sentence eCommerce operations executive briefing based on these store metrics: ' . json_encode($m);
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]]]),
				CURLOPT_TIMEOUT => 8
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$txt = trim((string)($d['choices'][0]['message']['content'] ?? ''));
				if ($txt !== '') return $txt;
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
				$txt = trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
				if ($txt !== '') return $txt;
			}
		}
		return $fallback;
	}

	public function generateBriefing(): array {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$currencyCode = (string)($this->config->get('config_currency') ?: 'USD');

		$q24 = $this->db->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND `date_added` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->row;
		$q30 = $this->db->query("SELECT COALESCE(SUM(total), 0) / 30 AS avg_rev, COUNT(*) AS cnt FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND `date_added` >= DATE_SUB(NOW(), INTERVAL 30 DAY)")->row;
		$pending = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "order` WHERE `order_status_id` = '1'")->row['c'] ?? 0);

		$lowStock = $this->db->query("SELECT p.product_id, pd.name, p.quantity FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1' AND p.quantity <= 5 ORDER BY p.quantity ASC LIMIT 5")->rows;
		$lowCount = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "product` WHERE `status` = '1' AND `quantity` <= 5")->row['c'] ?? 0);

		$highRisk = 0;
		if ($this->colExists('aifraud_score', 'risk_level')) {
			$highRisk = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifraud_score` WHERE `risk_level` = 'HIGH'")->row['c'] ?? 0);
		}
		$zeroHits = 0;
		$zeroTerms = [];
		if ($this->colExists('aisearch_log', 'result_count')) {
			$qCol = $this->colExists('aisearch_log', 'query_text') ? 'query_text' : ($this->colExists('aisearch_log', 'query') ? 'query' : '');
			$zeroHits = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aisearch_log` WHERE `result_count` = '0'")->row['c'] ?? 0);
			if ($qCol !== '') {
				$zt = $this->db->query("SELECT `" . $qCol . "` AS q FROM `" . DB_PREFIX . "aisearch_log` WHERE `result_count` = '0' GROUP BY `" . $qCol . "` ORDER BY COUNT(*) DESC LIMIT 3")->rows;
				$zeroTerms = array_filter(array_column($zt, 'q'));
			}
		}
		$churnCount = 0;
		if ($this->colExists('airfm_segment', 'segment_label')) {
			$churnCount = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "airfm_segment` WHERE `segment_label` IN ('At Risk','Hibernating')")->row['c'] ?? 0);
		} elseif ($this->colExists('airfm_score', 'segment')) {
			$churnCount = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "airfm_score` WHERE `segment` IN ('At Risk','Hibernating')")->row['c'] ?? 0);
		}

		$rev24 = (float)($q24['rev'] ?? 0);
		$avg30 = (float)($q30['avg_rev'] ?? 0);
		$orders24 = (int)($q24['cnt'] ?? 0);
		$rev24Fmt = $this->currency->format($rev24, $currencyCode);
		$avg30Fmt = $this->currency->format($avg30, $currencyCode);

		$actions = [];
		if ($highRisk > 0) $actions[] = 'Review ' . $highRisk . ' HIGH-risk fraud order(s) before capture/shipment';
		if ($pending > 0) $actions[] = 'Process ' . $pending . ' pending order(s) in queue';
		if ($lowCount > 0) $actions[] = 'Restock ' . $lowCount . ' low-inventory SKU(s)';
		if ($zeroHits > 0) $actions[] = 'Address ' . $zeroHits . ' zero-result search query logs' . ($zeroTerms ? ' (' . implode(', ', $zeroTerms) . ')' : '');
		if ($churnCount > 0) $actions[] = 'Trigger win-back campaign for ' . $churnCount . ' At-Risk/Hibernating customers';
		if (!$actions) $actions[] = 'Store metrics nominal — focus on merchandising and conversion tests.';

		$bullets = '<ul class="mb-0">';
		$bullets .= '<li><strong>24h Revenue:</strong> ' . htmlspecialchars($rev24Fmt, ENT_QUOTES, 'UTF-8') . ' across ' . $orders24 . ' order(s) (30d daily avg: ' . htmlspecialchars($avg30Fmt, ENT_QUOTES, 'UTF-8') . ')</li>';
		if ($lowStock) {
			$skus = [];
			foreach ($lowStock as $ls) $skus[] = html_entity_decode((string)$ls['name'], ENT_QUOTES, 'UTF-8') . ' (qty ' . (int)$ls['quantity'] . ')';
			$bullets .= '<li><strong>Low Inventory Watch:</strong> ' . htmlspecialchars(implode(', ', $skus), ENT_QUOTES, 'UTF-8') . '</li>';
		}
		foreach ($actions as $act) {
			$bullets .= '<li><strong>Action:</strong> ' . htmlspecialchars($act, ENT_QUOTES, 'UTF-8') . '</li>';
		}
		$bullets .= '</ul>';

		$mode = (string)($this->config->get('module_aidigest_mode') ?: 'local');
		$apiKey = (string)$this->config->get('module_aidigest_api_key');
		$narrative = $this->synthesizeNarrative([
			'orders_24h'       => $orders24,
			'rev_24h_fmt'      => $rev24Fmt,
			'avg_30d_fmt'      => $avg30Fmt,
			'pending_orders'   => $pending,
			'low_stock_count'  => $lowCount,
			'high_risk_orders' => $highRisk,
			'zero_hit_queries' => $zeroHits,
			'top_priority'     => $actions[0]
		], $mode, $apiKey);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "aidigest_brief` SET
			`brief_date` = CURDATE(),
			`orders_24h` = '" . $orders24 . "',
			`revenue_24h` = '" . $rev24 . "',
			`avg_daily_rev_30d` = '" . $avg30 . "',
			`pending_orders` = '" . $pending . "',
			`low_stock_count` = '" . $lowCount . "',
			`high_risk_orders` = '" . $highRisk . "',
			`zero_hit_queries` = '" . $zeroHits . "',
			`summary_html` = '" . $this->db->escape($bullets) . "',
			`ai_narrative` = '" . $this->db->escape($narrative) . "',
			`date_generated` = NOW()");

		return $this->getLatestBrief() ?: [];
	}

	public function getLatestBrief(): ?array {
		$this->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aidigest_brief` ORDER BY `brief_id` DESC LIMIT 1")->row;
		return $row ?: null;
	}

	public function getHistory(int $limit = 10): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aidigest_brief` ORDER BY `brief_id` DESC LIMIT " . max(1, $limit))->rows;
	}
}

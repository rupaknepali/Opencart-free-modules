<?php
namespace Opencart\Admin\Model\Extension\Aicohort\Module;
/**
 * Admin Model for AICohort: builds customer acquisition cohorts, repeat windows & first-order gateway SKUs.
 */
class Aicohort extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aicohort_row` (
			`cohort_month` varchar(16) NOT NULL,
			`cohort_size` int(11) NOT NULL DEFAULT '0',
			`m0_repeat_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`m1_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`m2_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`m3_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`avg_ltv` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`ai_note` text NOT NULL,
			`date_computed` datetime NOT NULL,
			PRIMARY KEY (`cohort_month`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aicohort_gateway` (
			`product_id` int(11) NOT NULL,
			`product_name` varchar(255) NOT NULL,
			`first_buyers` int(11) NOT NULL DEFAULT '0',
			`repeat_buyers` int(11) NOT NULL DEFAULT '0',
			`repeat_pct` decimal(6,2) NOT NULL DEFAULT '0.00',
			`avg_buyer_ltv` decimal(15,4) NOT NULL DEFAULT '0.0000',
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function buildExecutiveNote(int $buyers, int $cohorts, string $bestCohort, string $topGateway, string $mode, string $apiKey): string {
		$fallback = "Analyzed {$buyers} unique buyers across {$cohorts} acquisition cohort(s). Strongest repeat cohort: {$bestCohort}. Top First-Order Gateway SKU: {$topGateway}.";
		if ($mode === 'local' || $apiKey === '' || !function_exists('curl_init')) {
			return $fallback;
		}
		$prompt = "Write 1 concise analytics insight (<28 words) summarizing eCommerce cohort data: {$fallback}";
		if ($mode === 'openai') {
			$ch = curl_init('https://api.openai.com/v1/chat/completions');
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json', 'Authorization: Bearer ' . $apiKey],
				CURLOPT_POSTFIELDS => json_encode(['model' => 'gpt-4o-mini', 'messages' => [['role' => 'user', 'content' => $prompt]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$t = trim((string)($d['choices'][0]['message']['content'] ?? ''));
				if ($t !== '') return $t;
			}
		} elseif ($mode === 'gemini') {
			$ch = curl_init('https://generativelanguage.googleapis.com/v1beta/models/gemini-2.0-flash:generateContent?key=' . rawurlencode($apiKey));
			curl_setopt_array($ch, [
				CURLOPT_RETURNTRANSFER => true, CURLOPT_POST => true,
				CURLOPT_HTTPHEADER => ['Content-Type: application/json'],
				CURLOPT_POSTFIELDS => json_encode(['contents' => [['parts' => [['text' => $prompt]]]]]),
				CURLOPT_TIMEOUT => 6
			]);
			$resp = curl_exec($ch); $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE); curl_close($ch);
			if ($resp && $code === 200) {
				$d = json_decode((string)$resp, true);
				$t = trim((string)($d['candidates'][0]['content']['parts'][0]['text'] ?? ''));
				if ($t !== '') return $t;
			}
		}
		return $fallback;
	}

	public function recomputeCohorts(): array {
		$this->ensureTables();
		$orders = $this->db->query("SELECT `order_id`, LOWER(TRIM(`email`)) AS em, `total`, `date_added` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND `email` != '' ORDER BY `date_added` ASC, `order_id` ASC")->rows;

		$buyers = [];
		foreach ($orders as $o) {
			$em = (string)$o['em'];
			if (!isset($buyers[$em])) {
				$ts = strtotime((string)$o['date_added']) ?: time();
				$buyers[$em] = [
					'first_order_id' => (int)$o['order_id'],
					'first_ts'       => $ts,
					'cohort'         => date('Y-m', $ts),
					'orders'         => 0,
					'ltv'            => 0.0,
					'm0'             => false,
					'm1'             => false,
					'm2'             => false,
					'm3'             => false
				];
			} else {
				$ts = strtotime((string)$o['date_added']) ?: time();
				$days = (int)floor(($ts - $buyers[$em]['first_ts']) / 86400);
				if ($days <= 30) $buyers[$em]['m0'] = true;
				elseif ($days <= 60) $buyers[$em]['m1'] = true;
				elseif ($days <= 90) $buyers[$em]['m2'] = true;
				else $buyers[$em]['m3'] = true;
			}
			$buyers[$em]['orders']++;
			$buyers[$em]['ltv'] += (float)$o['total'];
		}

		$cohorts = [];
		$firstOrderMap = [];
		foreach ($buyers as $em => $b) {
			$c = $b['cohort'];
			if (!isset($cohorts[$c])) {
				$cohorts[$c] = ['size' => 0, 'm0' => 0, 'm1' => 0, 'm2' => 0, 'm3' => 0, 'ltv' => 0.0];
			}
			$cohorts[$c]['size']++;
			if ($b['m0']) $cohorts[$c]['m0']++;
			if ($b['m1']) $cohorts[$c]['m1']++;
			if ($b['m2']) $cohorts[$c]['m2']++;
			if ($b['m3']) $cohorts[$c]['m3']++;
			$cohorts[$c]['ltv'] += $b['ltv'];
			$firstOrderMap[$b['first_order_id']] = ['is_repeat' => ($b['orders'] > 1), 'ltv' => $b['ltv']];
		}

		$gateway = [];
		if ($firstOrderMap) {
			$ids = implode(',', array_map('intval', array_keys($firstOrderMap)));
			$items = $this->db->query("SELECT `order_id`, `product_id`, `name` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` IN (" . $ids . ")")->rows;
			foreach ($items as $it) {
				$oid = (int)$it['order_id'];
				$pid = (int)$it['product_id'];
				if (!isset($firstOrderMap[$oid])) continue;
				if (!isset($gateway[$pid])) {
					$gateway[$pid] = [
						'name' => html_entity_decode((string)$it['name'], ENT_QUOTES, 'UTF-8'),
						'first' => 0,
						'repeat' => 0,
						'ltv_sum' => 0.0
					];
				}
				$gateway[$pid]['first']++;
				if ($firstOrderMap[$oid]['is_repeat']) $gateway[$pid]['repeat']++;
				$gateway[$pid]['ltv_sum'] += $firstOrderMap[$oid]['ltv'];
			}
		}

		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aicohort_row`");
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aicohort_gateway`");

		$bestCohort = 'N/A';
		$bestRate = -1.0;
		foreach ($cohorts as $cm => $st) {
			$rate = $st['size'] > 0 ? (($st['m0'] + $st['m1'] + $st['m2'] + $st['m3']) / $st['size']) : 0.0;
			if ($rate > $bestRate) { $bestRate = $rate; $bestCohort = $cm; }
		}
		$topGateway = 'N/A';
		uasort($gateway, static fn($a, $b) => ($b['repeat'] <=> $a['repeat']) ?: ($b['first'] <=> $a['first']));
		foreach ($gateway as $pid => $g) {
			$rpct = $g['first'] > 0 ? round(($g['repeat'] / $g['first']) * 100, 2) : 0.0;
			$avgLtv = $g['first'] > 0 ? ($g['ltv_sum'] / $g['first']) : 0.0;
			if ($topGateway === 'N/A') $topGateway = $g['name'] . ' (' . $rpct . '% repeat)';
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aicohort_gateway` SET
				`product_id` = '" . (int)$pid . "',
				`product_name` = '" . $this->db->escape($g['name']) . "',
				`first_buyers` = '" . (int)$g['first'] . "',
				`repeat_buyers` = '" . (int)$g['repeat'] . "',
				`repeat_pct` = '" . $rpct . "',
				`avg_buyer_ltv` = '" . $avgLtv . "'");
		}

		$note = $this->buildExecutiveNote(count($buyers), count($cohorts), $bestCohort, $topGateway, (string)($this->config->get('module_aicohort_mode') ?: 'local'), (string)$this->config->get('module_aicohort_api_key'));
		krsort($cohorts);
		foreach ($cohorts as $cm => $st) {
			$sz = max(1, $st['size']);
			$this->db->query("INSERT INTO `" . DB_PREFIX . "aicohort_row` SET
				`cohort_month` = '" . $this->db->escape($cm) . "',
				`cohort_size` = '" . (int)$st['size'] . "',
				`m0_repeat_pct` = '" . round(($st['m0'] / $sz) * 100, 2) . "',
				`m1_pct` = '" . round(($st['m1'] / $sz) * 100, 2) . "',
				`m2_pct` = '" . round(($st['m2'] / $sz) * 100, 2) . "',
				`m3_pct` = '" . round(($st['m3'] / $sz) * 100, 2) . "',
				`avg_ltv` = '" . ($st['ltv'] / $sz) . "',
				`ai_note` = '" . $this->db->escape($note) . "',
				`date_computed` = NOW()");
		}

		return ['cohorts' => count($cohorts), 'buyers' => count($buyers), 'gateways' => count($gateway)];
	}

	public function getCohorts(): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aicohort_row` ORDER BY `cohort_month` DESC")->rows;
	}

	public function getGateways(int $limit = 10): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aicohort_gateway` ORDER BY `repeat_pct` DESC, `first_buyers` DESC LIMIT " . max(1, $limit))->rows;
	}
}

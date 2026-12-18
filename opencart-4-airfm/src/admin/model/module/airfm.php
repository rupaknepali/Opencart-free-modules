<?php
namespace Opencart\Admin\Model\Extension\Airfm\Module;
/**
 * Admin Model for AIRFM: RFM quintile scoring, churn risk probability & one-click coupon / wallet retention triggers.
 */
class Airfm extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "airfm_segment` (
			`customer_id` int(11) NOT NULL,
			`recency_days` int(11) NOT NULL DEFAULT '999',
			`order_count` int(11) NOT NULL DEFAULT '0',
			`lifetime_spend` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`rfm_score` varchar(16) NOT NULL DEFAULT '1-1-1',
			`churn_risk_pct` int(11) NOT NULL DEFAULT '0',
			`segment_label` varchar(64) NOT NULL DEFAULT 'Hibernating',
			`last_action` varchar(128) NOT NULL DEFAULT '',
			`date_computed` datetime NOT NULL,
			PRIMARY KEY (`customer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	private function scoreTier(float $val, array $sortedVals, bool $inverse = false): int {
		$n = count($sortedVals);
		if ($n <= 1) return 3;
		$pos = 0;
		foreach ($sortedVals as $i => $v) {
			if ($val >= $v) $pos = $i;
		}
		$q = (int)floor(($pos / max(1, $n - 1)) * 4) + 1;
		return $inverse ? (6 - $q) : $q;
	}

	public function scoreCustomers(int $atRiskDays = 45): int {
		$this->ensureTables();
		$rows = $this->db->query("SELECT c.customer_id,
				COUNT(o.order_id) AS order_cnt,
				COALESCE(SUM(o.total), 0) AS spend,
				COALESCE(DATEDIFF(NOW(), MAX(o.date_added)), 999) AS recency_days
			FROM `" . DB_PREFIX . "customer` c
			LEFT JOIN `" . DB_PREFIX . "order` o ON (o.customer_id = c.customer_id AND o.order_status_id > '0')
			WHERE c.status = '1'
			GROUP BY c.customer_id")->rows;

		if (!$rows) {
			return 0;
		}

		$recs = array_column($rows, 'recency_days'); sort($recs);
		$freqs = array_column($rows, 'order_cnt'); sort($freqs);
		$mons = array_column($rows, 'spend'); sort($mons);

		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "airfm_segment`");
		foreach ($rows as $row) {
			$cid = (int)$row['customer_id'];
			$rDays = max(0, (int)$row['recency_days']);
			$cnt = (int)$row['order_cnt'];
			$spend = round((float)$row['spend'], 4);

			$rScore = $cnt > 0 ? $this->scoreTier((float)$rDays, $recs, true) : 1;
			$fScore = $cnt > 0 ? $this->scoreTier((float)$cnt, $freqs, false) : 1;
			$mScore = $spend > 0 ? $this->scoreTier((float)$spend, $mons, false) : 1;

			if ($cnt === 0) {
				$churn = 85;
				$seg = 'No Orders Yet';
			} else {
				$churn = min(98, max(5, (int)round(($rDays / max(1, $atRiskDays)) * 55 + ($cnt === 1 ? 20 : 0))));
				if ($rScore >= 4 && $fScore >= 4 && $mScore >= 4) $seg = 'Champions';
				elseif ($fScore >= 3 && $rScore >= 3) $seg = 'Loyal Buyers';
				elseif ($mScore >= 3 && $rDays >= $atRiskDays) $seg = 'At-Risk VIP';
				elseif ($rScore <= 2 && $cnt > 0) $seg = 'About to Sleep';
				else $seg = 'Active Regulars';
			}

			$this->db->query("INSERT INTO `" . DB_PREFIX . "airfm_segment` SET
				`customer_id` = '" . $cid . "',
				`recency_days` = '" . $rDays . "',
				`order_count` = '" . $cnt . "',
				`lifetime_spend` = '" . $spend . "',
				`rfm_score` = '" . $rScore . '-' . $fScore . '-' . $mScore . "',
				`churn_risk_pct` = '" . $churn . "',
				`segment_label` = '" . $this->db->escape($seg) . "',
				`last_action` = '',
				`date_computed` = NOW()");
		}
		return count($rows);
	}

	public function issueWinBack(int $customerId, int $discountPct = 15, float $walletBonus = 10.0): array {
		$this->ensureTables();
		$cust = $this->db->query("SELECT `customer_id`, `firstname`, `lastname`, `email` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . $customerId . "' LIMIT 1")->row;
		if (!$cust) {
			return ['error' => 'Customer not found.'];
		}
		$code = 'RFM-' . $customerId . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 5));
		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET
			`name` = 'RFM Win-Back ({$this->db->escape($cust['email'])})',
			`code` = '" . $this->db->escape($code) . "',
			`type` = 'P',
			`discount` = '" . (float)$discountPct . "',
			`logged` = '1',
			`shipping` = '0',
			`total` = '0',
			`date_start` = CURDATE(),
			`date_end` = DATE_ADD(CURDATE(), INTERVAL 14 DAY),
			`uses_total` = '1',
			`uses_customer` = '1',
			`status` = '1',
			`date_added` = NOW()");

		$bonusNote = '';
		$hasWallet = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "cashbackwallet_tx'")->row;
		if ($walletBonus > 0 && $hasWallet) {
			$hasDesc = (bool)$this->db->query("SHOW COLUMNS FROM `" . DB_PREFIX . "cashbackwallet_tx` LIKE 'description'")->row;
			$noteCol = $hasDesc ? 'description' : 'note';
			$this->db->query("INSERT INTO `" . DB_PREFIX . "cashbackwallet_tx` SET
				`customer_id` = '" . $customerId . "',
				`order_id` = '0',
				`type` = 'adjust',
				`amount` = '" . (float)$walletBonus . "',
				`" . $noteCol . "` = 'AIRFM Retention Win-Back Bonus',
				`date_added` = NOW()");
			$bonusNote = ' + $' . number_format($walletBonus, 2) . ' CashbackWallet credit';
		}

		$actionMsg = "Coupon {$code} ({$discountPct}% off){$bonusNote}";
		$this->db->query("UPDATE `" . DB_PREFIX . "airfm_segment` SET `last_action` = '" . $this->db->escape($actionMsg) . "' WHERE `customer_id` = '" . $customerId . "'");
		return ['success' => true, 'message' => "Issued {$actionMsg} for {$cust['firstname']} {$cust['lastname']}."];
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "airfm_segment`")->row['c'] ?? 0);
		$champs = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "airfm_segment` WHERE `segment_label` = 'Champions'")->row['c'] ?? 0);
		$risk = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "airfm_segment` WHERE `churn_risk_pct` >= 65")->row['c'] ?? 0);
		return ['total' => $total, 'champions' => $champs, 'at_risk' => $risk];
	}

	public function getSegments(int $limit = 40): array {
		$this->ensureTables();
		return $this->db->query("SELECT sg.*, c.firstname, c.lastname, c.email
			FROM `" . DB_PREFIX . "airfm_segment` sg
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.customer_id = sg.customer_id)
			ORDER BY sg.lifetime_spend DESC, sg.order_count DESC LIMIT " . max(1, $limit))->rows;
	}
}

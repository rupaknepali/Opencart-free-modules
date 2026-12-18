<?php
namespace Opencart\Admin\Model\Extension\Aifraud\Module;
/**
 * Admin Model for AIFraud: scores order anomalies (mismatch, disposable email, IP velocity, value z-score).
 */
class Aifraud extends \Opencart\System\Engine\Model {
	private array $disposableDomains = ['mailinator.com', 'tempmail.com', 'yopmail.com', 'guerrillamail.com', '10minutemail.com', 'trashmail.com'];

	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aifraud_score` (
			`order_id` int(11) NOT NULL,
			`risk_score` int(11) NOT NULL DEFAULT '0',
			`risk_level` varchar(16) NOT NULL DEFAULT 'LOW',
			`signals_text` varchar(255) NOT NULL DEFAULT '',
			`ai_note` varchar(255) NOT NULL DEFAULT '',
			`date_scored` datetime NOT NULL,
			PRIMARY KEY (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function scoreOrder(int $orderId, float $avgTotal = 0.0): array {
		$this->ensureTables();
		$o = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$o) {
			return [];
		}
		if ($avgTotal <= 0) {
			$avgTotal = (float)($this->db->query("SELECT AVG(`total`) AS a FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0'")->row['a'] ?? 100.0);
		}
		$score = 0;
		$signals = [];

		$payC = (int)$o['payment_country_id'];
		$shipC = (int)$o['shipping_country_id'];
		if ($shipC > 0 && $payC > 0 && $shipC !== $payC) {
			$score += 30;
			$signals[] = 'Country mismatch';
		}

		$email = strtolower(trim((string)$o['email']));
		$domain = substr(strrchr($email, '@') ?: '', 1);
		if ($domain !== '' && in_array($domain, $this->disposableDomains, true)) {
			$score += 35;
			$signals[] = "Disposable email ({$domain})";
		}

		$ip = trim((string)$o['ip']);
		if ($ip !== '') {
			$vel = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "order` WHERE `ip` = '" . $this->db->escape($ip) . "' AND `date_added` >= DATE_SUB('" . $this->db->escape((string)$o['date_added']) . "', INTERVAL 24 HOUR)")->row['c'] ?? 0);
			if ($vel >= 3) {
				$score += 25;
				$signals[] = "IP velocity ({$vel} orders/24h)";
			}
		}

		$total = (float)$o['total'];
		if ($avgTotal > 0 && $total > ($avgTotal * 2.5)) {
			$score += 20;
			$signals[] = 'High order value anomaly';
		}
		if ((int)$o['customer_id'] === 0) {
			$score += 10;
			$signals[] = 'Guest checkout';
		}

		$score = min(100, $score);
		$level = $score >= 65 ? 'HIGH' : ($score >= 35 ? 'MEDIUM' : 'LOW');
		$sigStr = $signals ? implode(', ', $signals) : 'No anomaly signals';
		$note = $level === 'HIGH' ? 'Hold fulfillment and verify buyer ID/AVS before shipping.' : ($level === 'MEDIUM' ? 'Review mismatch or velocity flags prior to dispatch.' : 'Clean order velocity and consistent profile.');

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "aifraud_score` SET
			`order_id` = '" . $orderId . "',
			`risk_score` = '" . $score . "',
			`risk_level` = '" . $this->db->escape($level) . "',
			`signals_text` = '" . $this->db->escape($sigStr) . "',
			`ai_note` = '" . $this->db->escape($note) . "',
			`date_scored` = NOW()");
		return ['order_id' => $orderId, 'score' => $score, 'level' => $level, 'signals' => $sigStr];
	}

	public function scanRecentOrders(int $limit = 40): array {
		$this->ensureTables();
		$avgTotal = (float)($this->db->query("SELECT AVG(`total`) AS a FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0'")->row['a'] ?? 100.0);
		$rows = $this->db->query("SELECT `order_id` FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' ORDER BY `order_id` DESC LIMIT " . max(1, $limit))->rows;
		$high = 0;
		foreach ($rows as $r) {
			$res = $this->scoreOrder((int)$r['order_id'], $avgTotal);
			if (($res['level'] ?? '') === 'HIGH') {
				$high++;
			}
		}
		return ['scanned' => count($rows), 'high' => $high];
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifraud_score`")->row['c'] ?? 0);
		$high = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifraud_score` WHERE `risk_level` = 'HIGH'")->row['c'] ?? 0);
		$med = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aifraud_score` WHERE `risk_level` = 'MEDIUM'")->row['c'] ?? 0);
		return ['total' => $total, 'high' => $high, 'medium' => $med];
	}

	public function getScores(int $limit = 30): array {
		$this->ensureTables();
		return $this->db->query("SELECT fs.*, o.firstname, o.lastname, o.email, o.total, o.ip, o.date_added
			FROM `" . DB_PREFIX . "aifraud_score` fs
			LEFT JOIN `" . DB_PREFIX . "order` o ON (o.order_id = fs.order_id)
			ORDER BY fs.risk_score DESC, fs.order_id DESC LIMIT " . max(1, $limit))->rows;
	}
}

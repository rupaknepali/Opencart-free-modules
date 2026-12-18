<?php
namespace Opencart\Catalog\Controller\Extension\Aifraud\Module;
/**
 * Catalog Controller for AIFraud: scores new orders immediately on checkout confirmation.
 */
class Aifraud extends \Opencart\System\Engine\Controller {
	private array $disposableDomains = ['mailinator.com', 'tempmail.com', 'yopmail.com', 'guerrillamail.com', '10minutemail.com', 'trashmail.com'];

	public function onOrderSave(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aifraud_status')) {
			return;
		}
		$orderId = (int)($args[0] ?? 0);
		if ($orderId <= 0) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aifraud_score'")->row;
		if (!$tbl) {
			return;
		}
		$o = $this->db->query("SELECT * FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$o) {
			return;
		}
		$avgTotal = (float)($this->db->query("SELECT AVG(`total`) AS a FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0'")->row['a'] ?? 100.0);
		$score = 0;
		$signals = [];
		if ((int)$o['shipping_country_id'] > 0 && (int)$o['payment_country_id'] > 0 && (int)$o['shipping_country_id'] !== (int)$o['payment_country_id']) {
			$score += 30; $signals[] = 'Country mismatch';
		}
		$domain = substr(strrchr(strtolower(trim((string)$o['email'])), '@') ?: '', 1);
		if ($domain !== '' && in_array($domain, $this->disposableDomains, true)) {
			$score += 35; $signals[] = "Disposable email ({$domain})";
		}
		$ip = trim((string)$o['ip']);
		if ($ip !== '') {
			$vel = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "order` WHERE `ip` = '" . $this->db->escape($ip) . "' AND `date_added` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->row['c'] ?? 0);
			if ($vel >= 3) { $score += 25; $signals[] = "IP velocity ({$vel} orders/24h)"; }
		}
		if ($avgTotal > 0 && (float)$o['total'] > ($avgTotal * 2.5)) { $score += 20; $signals[] = 'High order value anomaly'; }
		if ((int)$o['customer_id'] === 0) { $score += 10; $signals[] = 'Guest checkout'; }

		$score = min(100, $score);
		$level = $score >= 65 ? 'HIGH' : ($score >= 35 ? 'MEDIUM' : 'LOW');
		$sigStr = $signals ? implode(', ', $signals) : 'No anomaly signals';
		$note = $level === 'HIGH' ? 'Hold fulfillment and verify buyer ID/AVS before shipping.' : ($level === 'MEDIUM' ? 'Review mismatch or velocity flags prior to dispatch.' : 'Clean order velocity and consistent profile.');

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "aifraud_score` SET `order_id` = '" . $orderId . "', `risk_score` = '" . $score . "', `risk_level` = '" . $this->db->escape($level) . "', `signals_text` = '" . $this->db->escape($sigStr) . "', `ai_note` = '" . $this->db->escape($note) . "', `date_scored` = NOW()");
	}
}

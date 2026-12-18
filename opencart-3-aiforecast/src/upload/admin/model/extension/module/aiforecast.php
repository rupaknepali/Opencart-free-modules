<?php
class ModelExtensionModuleAiforecast extends Model {
	public function ensureTables() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aiforecast_row` (
			`product_id` int(11) NOT NULL,
			`sold_30d` int(11) NOT NULL DEFAULT '0',
			`sold_90d` int(11) NOT NULL DEFAULT '0',
			`daily_rate` decimal(10,4) NOT NULL DEFAULT '0.0000',
			`stock_qty` int(11) NOT NULL DEFAULT '0',
			`lead_days` int(11) NOT NULL DEFAULT '7',
			`days_left` int(11) NOT NULL DEFAULT '999',
			`reorder_qty` int(11) NOT NULL DEFAULT '0',
			`risk_status` varchar(24) NOT NULL DEFAULT 'HEALTHY',
			`ai_note` varchar(255) NOT NULL DEFAULT '',
			`date_computed` datetime NOT NULL,
			PRIMARY KEY (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function runForecast($defaultLeadDays = 7, $coverDays = 30, $safetyDays = 7) {
		$this->ensureTables();
		$hasDropship = (bool)$this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "dropshippo_product'")->row;
		$leadMap = array();
		if ($hasDropship) {
			foreach ($this->db->query("SELECT dp.product_id, s.lead_days FROM `" . DB_PREFIX . "dropshippo_product` dp LEFT JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = dp.supplier_id)")->rows as $lr) {
				$leadMap[(int)$lr['product_id']] = max(1, (int)($lr['lead_days'] ?? $defaultLeadDays));
			}
		}

		$s30 = array();
		foreach ($this->db->query("SELECT op.product_id, SUM(op.quantity) AS q FROM `" . DB_PREFIX . "order_product` op INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id AND o.order_status_id > '0' AND o.date_added >= DATE_SUB(NOW(), INTERVAL 30 DAY)) GROUP BY op.product_id")->rows as $r) $s30[(int)$r['product_id']] = (int)$r['q'];
		$s90 = array();
		foreach ($this->db->query("SELECT op.product_id, SUM(op.quantity) AS q FROM `" . DB_PREFIX . "order_product` op INNER JOIN `" . DB_PREFIX . "order` o ON (o.order_id = op.order_id AND o.order_status_id > '0' AND o.date_added >= DATE_SUB(NOW(), INTERVAL 90 DAY)) GROUP BY op.product_id")->rows as $r) $s90[(int)$r['product_id']] = (int)$r['q'];

		$langId = (int)$this->config->get('config_language_id');
		$products = $this->db->query("SELECT p.product_id, p.quantity, pd.name FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = p.product_id AND pd.language_id = '" . $langId . "') WHERE p.status = '1'")->rows;
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "aiforecast_row`");
		$atRisk = 0;
		foreach ($products as $p) {
			$pid = (int)$p['product_id']; $qty = max(0, (int)$p['quantity']);
			$q30 = (int)($s30[$pid] ?? 0); $q90 = (int)($s90[$pid] ?? 0);
			$daily = (0.65 * ($q30 / 30.0)) + (0.35 * ($q90 / 90.0));
			$lead = (int)($leadMap[$pid] ?? $defaultLeadDays);
			$daysLeft = $daily > 0.001 ? (int)floor($qty / $daily) : 999;
			$reorder = max(0, (int)ceil($daily * ($lead + $coverDays + $safetyDays)) - $qty);
			if ($qty <= 0) { $status = 'STOCKOUT'; $note = $q90 > 0 ? "Out of stock with {$q90}x 90d demand — PO needed." : 'Zero stock; monitor.'; $atRisk++; }
			elseif ($daysLeft <= ($lead + $safetyDays)) { $status = 'REORDER NOW'; $note = "Covers ~{$daysLeft}d vs {$lead}d lead + {$safetyDays}d safety."; $atRisk++; }
			elseif ($daysLeft <= ($lead + $coverDays)) { $status = 'WATCH'; $note = "Covers ~{$daysLeft}d; reorder {$reorder} unit(s) soon."; }
			else { $status = 'HEALTHY'; $note = $daily > 0 ? "Healthy ~{$daysLeft}d cover." : 'Slow/zero recent movement.'; }

			$this->db->query("INSERT INTO `" . DB_PREFIX . "aiforecast_row` SET `product_id` = '" . $pid . "', `sold_30d` = '" . $q30 . "', `sold_90d` = '" . $q90 . "', `daily_rate` = '" . round($daily, 4) . "', `stock_qty` = '" . $qty . "', `lead_days` = '" . $lead . "', `days_left` = '" . min(999, $daysLeft) . "', `reorder_qty` = '" . $reorder . "', `risk_status` = '" . $this->db->escape($status) . "', `ai_note` = '" . $this->db->escape($note) . "', `date_computed` = NOW()");
		}
		return array('count' => count($products), 'at_risk' => $atRisk, 'dropship_synced' => $hasDropship);
	}

	public function getSummary() {
		$this->ensureTables();
		return array(
			'total' => (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aiforecast_row`")->row['c'] ?? 0),
			'urgent' => (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aiforecast_row` WHERE `risk_status` IN ('STOCKOUT','REORDER NOW')")->row['c'] ?? 0),
			'reorder_units' => (int)($this->db->query("SELECT COALESCE(SUM(`reorder_qty`),0) AS s FROM `" . DB_PREFIX . "aiforecast_row`")->row['s'] ?? 0)
		);
	}

	public function getRows($limit = 50) {
		$this->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		return $this->db->query("SELECT fr.*, pd.name, p.model FROM `" . DB_PREFIX . "aiforecast_row` fr LEFT JOIN `" . DB_PREFIX . "product` p ON (p.product_id = fr.product_id) LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = fr.product_id AND pd.language_id = '" . $langId . "') ORDER BY FIELD(fr.risk_status, 'REORDER NOW', 'STOCKOUT', 'WATCH', 'HEALTHY'), fr.days_left ASC, fr.sold_30d DESC LIMIT " . max(1, (int)$limit))->rows;
	}
}

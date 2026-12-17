<?php
namespace Opencart\Admin\Model\Extension\Tablerateshipping\Shipping;
/**
 * Admin DB model for TableRateShipping rate matrix & CSV import/export.
 */
class Tablerateshipping extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "tablerateshipping_rate` (
			`rate_id` int(11) NOT NULL AUTO_INCREMENT,
			`title` varchar(128) NOT NULL,
			`geo_zone_id` int(11) NOT NULL DEFAULT '0',
			`weight_min` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`weight_max` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`subtotal_min` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`subtotal_max` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`qty_min` int(11) NOT NULL DEFAULT '0',
			`qty_max` int(11) NOT NULL DEFAULT '0',
			`cost` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`rate_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function seedDefaultsIfEmpty(): void {
		$this->ensureTables();
		$cnt = (int)($this->db->query("SELECT COUNT(*) AS cnt FROM `" . DB_PREFIX . "tablerateshipping_rate`")->row['cnt'] ?? 0);
		if ($cnt === 0) {
			$this->addRate([
				'title'        => 'Matrix Standard Shipping (Under $150)',
				'geo_zone_id'  => 0,
				'weight_min'   => 0,
				'weight_max'   => 50,
				'subtotal_min' => 0,
				'subtotal_max' => 149.99,
				'qty_min'      => 1,
				'qty_max'      => 0,
				'cost'         => 9.95,
				'status'       => 1
			]);
			$this->addRate([
				'title'        => 'Matrix Express Insured ($150+)',
				'geo_zone_id'  => 0,
				'weight_min'   => 0,
				'weight_max'   => 0,
				'subtotal_min' => 150,
				'subtotal_max' => 0,
				'qty_min'      => 1,
				'qty_max'      => 0,
				'cost'         => 4.95,
				'status'       => 1
			]);
		}
	}

	public function getRates(): array {
		$this->ensureTables();
		return $this->db->query("SELECT tr.*, gz.name AS geo_zone_name
			FROM `" . DB_PREFIX . "tablerateshipping_rate` tr
			LEFT JOIN `" . DB_PREFIX . "geo_zone` gz ON (gz.geo_zone_id = tr.geo_zone_id)
			ORDER BY tr.geo_zone_id ASC, tr.subtotal_min ASC, tr.weight_min ASC, tr.rate_id ASC")->rows;
	}

	public function addRate(array $d): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "tablerateshipping_rate` SET
			`title` = '" . $this->db->escape(trim((string)($d['title'] ?? 'Table Rate'))) . "',
			`geo_zone_id` = '" . max(0, (int)($d['geo_zone_id'] ?? 0)) . "',
			`weight_min` = '" . (float)($d['weight_min'] ?? 0) . "',
			`weight_max` = '" . (float)($d['weight_max'] ?? 0) . "',
			`subtotal_min` = '" . (float)($d['subtotal_min'] ?? 0) . "',
			`subtotal_max` = '" . (float)($d['subtotal_max'] ?? 0) . "',
			`qty_min` = '" . max(0, (int)($d['qty_min'] ?? 0)) . "',
			`qty_max` = '" . max(0, (int)($d['qty_max'] ?? 0)) . "',
			`cost` = '" . max(0, (float)($d['cost'] ?? 0)) . "',
			`status` = '" . (int)!empty($d['status']) . "'");
	}

	public function deleteRate(int $rateId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "tablerateshipping_rate` WHERE `rate_id` = '" . $rateId . "'");
	}

	public function clearRates(): void {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "tablerateshipping_rate`");
	}
}

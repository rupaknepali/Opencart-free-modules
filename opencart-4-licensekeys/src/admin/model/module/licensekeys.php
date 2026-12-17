<?php
namespace Opencart\Admin\Model\Extension\Licensekeys\Module;
/**
 * Admin DB model for LicenseKeys pool and order key assignments.
 */
class Licensekeys extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "licensekeys_key` (
			`key_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`license_key` varchar(255) NOT NULL,
			`order_id` int(11) NOT NULL DEFAULT '0',
			`customer_id` int(11) NOT NULL DEFAULT '0',
			`email` varchar(96) NOT NULL DEFAULT '',
			`status` tinyint(1) NOT NULL DEFAULT '0',
			`date_added` datetime NOT NULL,
			`date_assigned` datetime DEFAULT NULL,
			PRIMARY KEY (`key_id`),
			KEY `product_status` (`product_id`, `status`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function importKeys(int $productId, array $rawKeys): array {
		$added = 0;
		$skipped = 0;
		foreach ($rawKeys as $raw) {
			$key = trim((string)$raw);
			if ($key === '') {
				continue;
			}
			$dup = $this->db->query("SELECT `key_id` FROM `" . DB_PREFIX . "licensekeys_key` WHERE `product_id` = '" . $productId . "' AND `license_key` = '" . $this->db->escape($key) . "' LIMIT 1");
			if ($dup->num_rows) {
				$skipped++;
				continue;
			}
			$this->db->query("INSERT INTO `" . DB_PREFIX . "licensekeys_key` SET
				`product_id` = '" . $productId . "',
				`license_key` = '" . $this->db->escape($key) . "',
				`status` = '0',
				`date_added` = NOW()");
			$added++;
		}
		return ['added' => $added, 'skipped' => $skipped];
	}

	public function getKeys(int $productId = 0, int $limit = 100): array {
		$langId = (int)$this->config->get('config_language_id');
		$sql = "SELECT lk.*, pd.name AS product_name
			FROM `" . DB_PREFIX . "licensekeys_key` lk
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = lk.product_id AND pd.language_id = '" . $langId . "')";
		if ($productId > 0) {
			$sql .= " WHERE lk.product_id = '" . $productId . "'";
		}
		$sql .= " ORDER BY lk.status ASC, lk.key_id DESC LIMIT " . max(1, $limit);
		return $this->db->query($sql)->rows;
	}

	public function getSummary(): array {
		$row = $this->db->query("SELECT
			COUNT(*) AS total,
			SUM(CASE WHEN `status` = 0 THEN 1 ELSE 0 END) AS available,
			SUM(CASE WHEN `status` = 1 THEN 1 ELSE 0 END) AS assigned
			FROM `" . DB_PREFIX . "licensekeys_key`")->row;
		return [
			'total'     => (int)($row['total'] ?? 0),
			'available' => (int)($row['available'] ?? 0),
			'assigned'  => (int)($row['assigned'] ?? 0)
		];
	}

	public function deleteKey(int $keyId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "licensekeys_key` WHERE `key_id` = '" . $keyId . "'");
	}
}

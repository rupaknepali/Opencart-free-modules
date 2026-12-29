<?php
namespace Opencart\Admin\Model\Extension\Passkeys\Module;

class Passkeys extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "passkey_credential` (
			`passkey_id` INT(11) NOT NULL AUTO_INCREMENT,
			`customer_id` INT(11) NOT NULL DEFAULT 0,
			`user_id` INT(11) NOT NULL DEFAULT 0,
			`credential_id` VARCHAR(512) NOT NULL,
			`public_key` TEXT NOT NULL,
			`sign_count` INT(11) UNSIGNED NOT NULL DEFAULT 0,
			`aaguid` VARCHAR(64) NOT NULL DEFAULT '',
			`label` VARCHAR(128) NOT NULL DEFAULT '',
			`transports` VARCHAR(255) NOT NULL DEFAULT '',
			`last_used_at` DATETIME NULL DEFAULT NULL,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`passkey_id`),
			KEY `idx_customer_id` (`customer_id`),
			KEY `idx_credential_id` (`credential_id`(191))
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "passkey_credential`");
	}

	public function getCredentials(int $start = 0, int $limit = 50): array {
		if ($start < 0) {
			$start = 0;
		}
		if ($limit < 1) {
			$limit = 20;
		}

		$query = $this->db->query("SELECT p.*, CONCAT(c.firstname, ' ', c.lastname) AS customer_name, c.email AS customer_email
			FROM `" . DB_PREFIX . "passkey_credential` p
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.customer_id = p.customer_id)
			ORDER BY p.date_added DESC
			LIMIT " . (int)$start . "," . (int)$limit);

		return $query->rows;
	}

	public function getTotalCredentials(): int {
		$query = $this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "passkey_credential`");

		return (int)$query->row['total'];
	}

	public function deleteCredential(int $passkey_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "passkey_credential` WHERE `passkey_id` = '" . (int)$passkey_id . "'");
	}
}

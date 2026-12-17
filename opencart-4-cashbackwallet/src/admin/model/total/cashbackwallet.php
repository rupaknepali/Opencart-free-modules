<?php
namespace Opencart\Admin\Model\Extension\Cashbackwallet\Total;
/**
 * Admin DB model for CashbackWallet transaction ledger.
 */
class Cashbackwallet extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "cashbackwallet_tx` (
			`tx_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_id` int(11) NOT NULL,
			`order_id` int(11) NOT NULL DEFAULT '0',
			`type` varchar(16) NOT NULL DEFAULT 'admin',
			`amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`description` varchar(255) NOT NULL DEFAULT '',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`tx_id`),
			KEY `cust_idx` (`customer_id`),
			KEY `ord_type` (`order_id`, `type`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function creditCustomer(int $customerId, float $amount, string $description): void {
		$this->ensureTables();
		$this->db->query("INSERT INTO `" . DB_PREFIX . "cashbackwallet_tx` SET
			`customer_id` = '" . $customerId . "',
			`order_id` = '0',
			`type` = 'admin',
			`amount` = '" . $amount . "',
			`description` = '" . $this->db->escape($description) . "',
			`date_added` = NOW()");
	}

	public function getSummary(): array {
		$this->ensureTables();
		$row = $this->db->query("SELECT
			COALESCE(SUM(CASE WHEN amount > 0 THEN amount ELSE 0 END), 0) AS credited,
			COALESCE(SUM(CASE WHEN amount < 0 THEN -amount ELSE 0 END), 0) AS redeemed,
			COALESCE(SUM(amount), 0) AS liability
			FROM `" . DB_PREFIX . "cashbackwallet_tx`")->row;
		return [
			'credited'  => (float)($row['credited'] ?? 0),
			'redeemed'  => (float)($row['redeemed'] ?? 0),
			'liability' => max(0.0, (float)($row['liability'] ?? 0))
		];
	}

	public function getTransactions(int $limit = 100): array {
		$this->ensureTables();
		return $this->db->query("SELECT w.*, c.firstname, c.lastname, c.email
			FROM `" . DB_PREFIX . "cashbackwallet_tx` w
			LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.customer_id = w.customer_id)
			ORDER BY w.tx_id DESC LIMIT " . max(1, $limit))->rows;
	}
}

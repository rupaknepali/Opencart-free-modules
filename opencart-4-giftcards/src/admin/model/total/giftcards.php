<?php
namespace Opencart\Admin\Model\Extension\Giftcards\Total;
/**
 * Admin DB model for GiftCards: card ledger, issuance, balance history.
 */
class Giftcards extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "giftcards_card` (
			`card_id` int(11) NOT NULL AUTO_INCREMENT,
			`code` varchar(64) NOT NULL,
			`recipient_name` varchar(128) NOT NULL DEFAULT '',
			`recipient_email` varchar(128) NOT NULL DEFAULT '',
			`sender_name` varchar(128) NOT NULL DEFAULT '',
			`message` text NOT NULL,
			`theme` varchar(32) NOT NULL DEFAULT 'Classic',
			`initial_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`balance` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`order_id` int(11) NOT NULL DEFAULT '0',
			`status` tinyint(1) NOT NULL DEFAULT '1',
			`date_added` datetime NOT NULL,
			`date_expires` date DEFAULT NULL,
			PRIMARY KEY (`card_id`),
			UNIQUE KEY `code` (`code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "giftcards_history` (
			`history_id` int(11) NOT NULL AUTO_INCREMENT,
			`card_id` int(11) NOT NULL,
			`order_id` int(11) NOT NULL DEFAULT '0',
			`amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`note` varchar(255) NOT NULL DEFAULT '',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`history_id`),
			KEY `card_id` (`card_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function createCard(array $d): string {
		$this->ensureTables();
		$code = strtoupper(preg_replace('/[^A-Z0-9-]/i', '', (string)($d['code'] ?? '')));
		if ($code === '') {
			$code = 'GC-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4)) . '-' . strtoupper(substr(bin2hex(random_bytes(3)), 0, 4));
		}
		$amt = max(0.01, (float)($d['amount'] ?? 25));
		$days = max(1, (int)($d['expiry_days'] ?? 365));
		$exp = date('Y-m-d', strtotime('+' . $days . ' days'));

		$this->db->query("INSERT INTO `" . DB_PREFIX . "giftcards_card` SET
			`code` = '" . $this->db->escape($code) . "',
			`recipient_name` = '" . $this->db->escape((string)($d['recipient_name'] ?? '')) . "',
			`recipient_email` = '" . $this->db->escape((string)($d['recipient_email'] ?? '')) . "',
			`sender_name` = '" . $this->db->escape((string)($d['sender_name'] ?? 'Store Admin')) . "',
			`message` = '" . $this->db->escape((string)($d['message'] ?? '')) . "',
			`theme` = '" . $this->db->escape((string)($d['theme'] ?? 'Classic')) . "',
			`initial_amount` = '" . $amt . "',
			`balance` = '" . $amt . "',
			`order_id` = '" . (int)($d['order_id'] ?? 0) . "',
			`status` = '1',
			`date_added` = NOW(),
			`date_expires` = '" . $this->db->escape($exp) . "'");
		$cardId = $this->db->getLastId();

		$this->db->query("INSERT INTO `" . DB_PREFIX . "giftcards_history` SET
			`card_id` = '" . $cardId . "',
			`order_id` = '" . (int)($d['order_id'] ?? 0) . "',
			`amount` = '" . $amt . "',
			`note` = 'Gift card issued',
			`date_added` = NOW()");
		return $code;
	}

	public function getSummary(): array {
		$this->ensureTables();
		$row = $this->db->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(initial_amount),0) AS issued, COALESCE(SUM(balance),0) AS remaining FROM `" . DB_PREFIX . "giftcards_card`")->row;
		return [
			'count'     => (int)($row['cnt'] ?? 0),
			'issued'    => (float)($row['issued'] ?? 0),
			'remaining' => (float)($row['remaining'] ?? 0)
		];
	}

	public function getCards(int $limit = 100): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "giftcards_card` ORDER BY `card_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	public function deleteCard(int $cardId): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "giftcards_history` WHERE `card_id` = '" . $cardId . "'");
		$this->db->query("DELETE FROM `" . DB_PREFIX . "giftcards_card` WHERE `card_id` = '" . $cardId . "'");
	}
}

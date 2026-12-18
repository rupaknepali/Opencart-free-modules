<?php
/**
 * Admin Model for OC3 AINegotiator: schema setup & negotiation KPIs.
 */
class ModelExtensionModuleAinegotiator extends Model {
	public function ensureTables() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "ainegotiator_offer` (
			`offer_id` int(11) NOT NULL AUTO_INCREMENT,
			`product_id` int(11) NOT NULL,
			`product_name` varchar(255) NOT NULL DEFAULT '',
			`customer_email` varchar(128) NOT NULL DEFAULT '',
			`offer_qty` int(11) NOT NULL DEFAULT '1',
			`list_price` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`offer_price` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`counter_price` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`status` varchar(16) NOT NULL DEFAULT 'DECLINED',
			`coupon_code` varchar(32) NOT NULL DEFAULT '',
			`ai_reply` text NOT NULL,
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`offer_id`),
			KEY `idx_prod` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getSummary() {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "ainegotiator_offer`")->row['c'] ?? 0);
		$accepted = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "ainegotiator_offer` WHERE `status` = 'ACCEPTED'")->row['c'] ?? 0);
		$countered = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "ainegotiator_offer` WHERE `status` = 'COUNTERED'")->row['c'] ?? 0);
		return array('total' => $total, 'accepted' => $accepted, 'countered' => $countered);
	}

	public function getOffers($limit = 25) {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "ainegotiator_offer` ORDER BY `offer_id` DESC LIMIT " . max(1, (int)$limit))->rows;
	}
}

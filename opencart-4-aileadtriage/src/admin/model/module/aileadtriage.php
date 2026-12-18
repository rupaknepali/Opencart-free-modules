<?php
namespace Opencart\Admin\Model\Extension\Aileadtriage\Module;
/**
 * Admin Model for AILeadTriage: lead classification queue & KPI counts.
 */
class Aileadtriage extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "aileadtriage` (
			`lead_id` int(11) NOT NULL AUTO_INCREMENT,
			`customer_name` varchar(128) NOT NULL DEFAULT '',
			`customer_email` varchar(128) NOT NULL DEFAULT '',
			`enquiry` text NOT NULL,
			`intent_label` varchar(48) NOT NULL DEFAULT 'Pre-Sale Question',
			`spam_score` int(11) NOT NULL DEFAULT '0',
			`matched_products` varchar(255) NOT NULL DEFAULT '',
			`draft_reply` text NOT NULL,
			`status` varchar(16) NOT NULL DEFAULT 'NEW',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`lead_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getSummary(): array {
		$this->ensureTables();
		$total = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aileadtriage`")->row['c'] ?? 0);
		$highIntent = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aileadtriage` WHERE `intent_label` IN ('Wholesale Quote','Pre-Sale Question')")->row['c'] ?? 0);
		$spam = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "aileadtriage` WHERE `intent_label` = 'Likely Spam'")->row['c'] ?? 0);
		return ['total' => $total, 'high_intent' => $highIntent, 'spam' => $spam];
	}

	public function getLeads(int $limit = 25): array {
		$this->ensureTables();
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "aileadtriage` ORDER BY `lead_id` DESC LIMIT " . max(1, $limit))->rows;
	}

	public function markReviewed(int $leadId): void {
		$this->ensureTables();
		$this->db->query("UPDATE `" . DB_PREFIX . "aileadtriage` SET `status` = 'REVIEWED' WHERE `lead_id` = '" . $leadId . "'");
	}
}

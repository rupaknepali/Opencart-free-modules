<?php
namespace Opencart\Admin\Model\Extension\Vatvalidator\Total;
/**
 * Admin DB model for VatValidator order tax logs.
 */
class Vatvalidator extends \Opencart\System\Engine\Model {
	public function ensureTables(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "vatvalidator_order` (
			`vat_order_id` int(11) NOT NULL AUTO_INCREMENT,
			`order_id` int(11) NOT NULL,
			`vat_number` varchar(64) NOT NULL,
			`country_code` varchar(4) NOT NULL,
			`company_name` varchar(255) NOT NULL DEFAULT '',
			`validation_mode` varchar(32) NOT NULL DEFAULT 'format',
			`exempted_amount` decimal(15,4) NOT NULL DEFAULT '0.0000',
			`date_added` datetime NOT NULL,
			PRIMARY KEY (`vat_order_id`),
			UNIQUE KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function getValidatedOrders(int $limit = 100): array {
		return $this->db->query("SELECT vo.*, o.firstname, o.lastname, o.email, o.total
			FROM `" . DB_PREFIX . "vatvalidator_order` vo
			LEFT JOIN `" . DB_PREFIX . "order` o ON (o.order_id = vo.order_id)
			ORDER BY vo.vat_order_id DESC LIMIT " . max(1, $limit))->rows;
	}
}

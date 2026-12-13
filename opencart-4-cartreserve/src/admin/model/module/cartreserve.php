<?php
namespace Opencart\Admin\Model\Extension\Cartreserve\Module;
/**
 * Cart Stock Reservation: the hold table and the list on the settings page.
 */
class Cartreserve extends \Opencart\System\Engine\Model {
	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "cartreserve` (
			`session_id` varchar(32) NOT NULL,
			`product_id` int(11) NOT NULL,
			`customer_id` int(11) NOT NULL,
			`quantity` int(5) NOT NULL,
			`date_added` datetime NOT NULL,
			`date_expire` datetime NOT NULL,
			PRIMARY KEY (`session_id`, `product_id`),
			KEY `product_expire` (`product_id`, `date_expire`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "cartreserve`");
	}

	/**
	 * Holds that have not ended yet, soonest end first.
	 */
	public function getHolds(): array {
		return $this->db->query("SELECT `r`.*, TIMESTAMPDIFF(SECOND, NOW(), `r`.`date_expire`) AS `seconds`, `pd`.`name`, `p`.`quantity` AS `stock`, `c`.`firstname`, `c`.`lastname` FROM `" . DB_PREFIX . "cartreserve` `r` LEFT JOIN `" . DB_PREFIX . "product` `p` ON (`r`.`product_id` = `p`.`product_id`) LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`r`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') LEFT JOIN `" . DB_PREFIX . "customer` `c` ON (`r`.`customer_id` = `c`.`customer_id`) WHERE `r`.`date_expire` > NOW() ORDER BY `r`.`date_expire` ASC LIMIT 100")->rows;
	}

	/**
	 * Ends a hold now. The product stays in the shopper's cart.
	 */
	public function release(string $session_id, int $product_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "cartreserve` SET `date_expire` = NOW() WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND `product_id` = '" . (int)$product_id . "'");
	}
}

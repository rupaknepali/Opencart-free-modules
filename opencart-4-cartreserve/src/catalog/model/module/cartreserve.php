<?php
namespace Opencart\Catalog\Model\Extension\Cartreserve\Module;
/**
 * Cart Stock Reservation: one hold per browser session and product. A hold counts against the stock other
 * shoppers can add until it expires. Expired rows are kept for a day so the cart can say the hold ended.
 */
class Cartreserve extends \Opencart\System\Engine\Model {
	public function getHeldByOthers(int $product_id, string $session_id): int {
		return (int)$this->db->query("SELECT COALESCE(SUM(`quantity`), 0) AS `total` FROM `" . DB_PREFIX . "cartreserve` WHERE `product_id` = '" . (int)$product_id . "' AND `session_id` != '" . $this->db->escape($session_id) . "' AND `date_expire` > NOW()")->row['total'];
	}

	/**
	 * This session's holds, with the seconds left counted by the database clock.
	 */
	public function getHolds(string $session_id): array {
		$holds = [];

		foreach ($this->db->query("SELECT `product_id`, `quantity`, `date_expire`, TIMESTAMPDIFF(SECOND, NOW(), `date_expire`) AS `seconds` FROM `" . DB_PREFIX . "cartreserve` WHERE `session_id` = '" . $this->db->escape($session_id) . "'")->rows as $row) {
			$holds[(int)$row['product_id']] = $row;
		}

		return $holds;
	}

	/**
	 * Holds $quantity units for $minutes from now (a new hold, or a bigger one).
	 */
	public function setHold(string $session_id, int $customer_id, int $product_id, int $quantity, int $minutes): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "cartreserve` SET `session_id` = '" . $this->db->escape($session_id) . "', `customer_id` = '" . (int)$customer_id . "', `product_id` = '" . (int)$product_id . "', `quantity` = '" . (int)$quantity . "', `date_added` = NOW(), `date_expire` = DATE_ADD(NOW(), INTERVAL " . (int)$minutes . " MINUTE) ON DUPLICATE KEY UPDATE `customer_id` = VALUES(`customer_id`), `quantity` = VALUES(`quantity`), `date_added` = NOW(), `date_expire` = VALUES(`date_expire`)");
	}

	/**
	 * A smaller cart quantity keeps the same end time.
	 */
	public function reduceHold(string $session_id, int $product_id, int $quantity): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "cartreserve` SET `quantity` = '" . (int)$quantity . "' WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND `product_id` = '" . (int)$product_id . "'");
	}

	public function deleteHold(string $session_id, int $product_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cartreserve` WHERE `session_id` = '" . $this->db->escape($session_id) . "' AND `product_id` = '" . (int)$product_id . "'");
	}

	public function deleteHolds(string $session_id): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cartreserve` WHERE `session_id` = '" . $this->db->escape($session_id) . "'");
	}

	public function deleteOld(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "cartreserve` WHERE `date_expire` < DATE_SUB(NOW(), INTERVAL 1 DAY)");
	}

	/**
	 * product_id => units in this shopper's cart, all options together.
	 */
	public function getCartQuantities(): array {
		$quantities = [];

		foreach ($this->cart->getProducts() as $product) {
			$quantities[(int)$product['product_id']] = ($quantities[(int)$product['product_id']] ?? 0) + (int)$product['quantity'];
		}

		return $quantities;
	}

	/**
	 * Stock and settings for one product: only products that subtract stock, and (with a threshold) only
	 * when stock is low, get holds.
	 */
	public function getStock(int $product_id): array {
		return $this->db->query("SELECT `p`.`quantity`, `p`.`subtract`, `pd`.`name` FROM `" . DB_PREFIX . "product` `p` LEFT JOIN `" . DB_PREFIX . "product_description` `pd` ON (`p`.`product_id` = `pd`.`product_id` AND `pd`.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE `p`.`product_id` = '" . (int)$product_id . "'")->row;
	}
}

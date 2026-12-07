<?php
namespace Opencart\Catalog\Model\Extension\Lowestprice\Module;
/**
 * Lowest Price in the Last 30 Days: daily price history and the reference price for reduced products.
 */
class Lowestprice extends \Opencart\System\Engine\Model {
	/**
	 * A subquery for the active special (1) or quantity-1 discount (0) of product `p` for customer group `cg`,
	 * with the same rules as the store front in OpenCart 4.1. Prices are without tax.
	 */
	private function dealSql(int $special): string {
		$price = "(CASE WHEN `d`.`type` = 'P' THEN (`p`.`price` - (`p`.`price` * (`d`.`price` / 100))) WHEN `d`.`type` = 'S' THEN (`p`.`price` - `d`.`price`) ELSE `d`.`price` END)";

		return "(SELECT " . $price . " FROM `" . DB_PREFIX . "product_discount` `d` WHERE `d`.`product_id` = `p`.`product_id` AND `d`.`customer_group_id` = `cg`.`customer_group_id` AND `d`.`quantity` = '1' AND `d`.`special` = '" . (int)$special . "' AND (`d`.`date_start` = '0000-00-00' OR `d`.`date_start` <= NOW()) AND (`d`.`date_end` = '0000-00-00' OR `d`.`date_end` > NOW()) ORDER BY `d`.`priority` ASC, `d`.`price` ASC LIMIT 1)";
	}

	/**
	 * The price a customer pays today: the special, else the quantity-1 discount, else the product price.
	 */
	private function priceSql(): string {
		return "COALESCE(" . $this->dealSql(1) . ", " . $this->dealSql(0) . ", `p`.`price`)";
	}

	/**
	 * Record today's price of one product (or all products) for every customer group. If the price changes
	 * during the day, the lowest one is kept.
	 */
	public function snapshot(int $product_id = 0): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "lowestprice_history` (`product_id`, `customer_group_id`, `date`, `price`)
			SELECT `p`.`product_id`, `cg`.`customer_group_id`, '" . $this->db->escape(date('Y-m-d')) . "', " . $this->priceSql() . "
			FROM `" . DB_PREFIX . "product` `p` CROSS JOIN `" . DB_PREFIX . "customer_group` `cg`
			WHERE " . ($product_id ? "`p`.`product_id` = '" . (int)$product_id . "'" : "1") . "
			ON DUPLICATE KEY UPDATE `price` = LEAST(`" . DB_PREFIX . "lowestprice_history`.`price`, VALUES(`price`))");
	}

	/**
	 * The reference price for a reduced product: the lowest price in the $days days before the current
	 * reduction started. The start is the day after the last recorded day with a higher price.
	 *
	 * Returns ['price' => float, 'start' => 'Y-m-d'], or [] when the history does not reach back to a
	 * day before the reduction (a new install, or a product that has been on special since then).
	 */
	public function getPrior(int $product_id, int $customer_group_id, float $current, int $days): array {
		$query = $this->db->query("SELECT `date`, `price` FROM `" . DB_PREFIX . "lowestprice_history` WHERE `product_id` = '" . (int)$product_id . "' AND `customer_group_id` = '" . (int)$customer_group_id . "' ORDER BY `date` DESC LIMIT 800");

		// Walk back from today over the days at the reduced price (or lower). Today's row can be older than a
		// special added since (by an import, for example), so today counts at the current price.
		$today = date('Y-m-d');
		$start = $today;
		$found = false;

		foreach ($query->rows as $row) {
			$price = $row['date'] == $today ? min((float)$row['price'], $current) : (float)$row['price'];

			if ($price > $current + 0.00001) {
				$found = true;

				break;
			}

			$start = $row['date'];
		}

		if (!$found) {
			return [];
		}

		$from = date('Y-m-d', strtotime($start . ' -' . (int)$days . ' days'));

		$lowest = $this->db->query("SELECT MIN(`price`) AS `price` FROM `" . DB_PREFIX . "lowestprice_history` WHERE `product_id` = '" . (int)$product_id . "' AND `customer_group_id` = '" . (int)$customer_group_id . "' AND `date` >= '" . $this->db->escape($from) . "' AND `date` < '" . $this->db->escape($start) . "'")->row;

		if ($lowest['price'] === null) {
			return [];
		}

		return ['price' => (float)$lowest['price'], 'start' => $start];
	}

	/**
	 * Regular price, special (null when there is none) and tax class of one product for one customer group.
	 */
	public function getProduct(int $product_id, int $customer_group_id): array {
		return $this->db->query("SELECT `p`.`price`, `p`.`tax_class_id`, " . $this->dealSql(1) . " AS `special`
			FROM `" . DB_PREFIX . "product` `p` CROSS JOIN (SELECT '" . (int)$customer_group_id . "' AS `customer_group_id`) `cg`
			WHERE `p`.`product_id` = '" . (int)$product_id . "'")->row;
	}

	/**
	 * Once a day, on the first store front request that needs it: record every product's price and drop
	 * history older than 400 days.
	 */
	public function daily(): void {
		$today = date('Y-m-d');

		if ($this->config->get('module_lowestprice_day') === $today) {
			return;
		}

		$this->config->set('module_lowestprice_day', $today);

		$this->snapshot();

		$this->db->query("DELETE FROM `" . DB_PREFIX . "lowestprice_history` WHERE `date` < '" . $this->db->escape(date('Y-m-d', strtotime('-400 days'))) . "'");

		$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_lowestprice' AND `key` = 'module_lowestprice_day'");
		$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'module_lowestprice', `key` = 'module_lowestprice_day', `value` = '" . $this->db->escape($today) . "', `serialized` = '0'");
	}
}

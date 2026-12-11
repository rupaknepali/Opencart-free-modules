<?php
namespace Opencart\Admin\Model\Extension\Adminsearch\Module;
/**
 * Admin Global Search: one query per result group. $like is the search text, HTML-encoded like the names
 * OpenCart stores, with % and _ escaped.
 */
class Adminsearch extends \Opencart\System\Engine\Model {
	private function like(string $text): string {
		return "'%" . $this->db->escape(addcslashes($text, '%_\\')) . "%'";
	}

	public function getOrders(string $text, int $limit): array {
		$like = $this->like($text);

		$where = "CONCAT(o.`firstname`, ' ', o.`lastname`) LIKE " . $like . " OR o.`email` LIKE " . $like . " OR o.`telephone` LIKE " . $like;

		if (ctype_digit($text)) {
			// One digit is only an order ID; longer numbers can also be part of a phone number.
			$where = "o.`order_id` = '" . (int)$text . "'" . (oc_strlen($text) > 1 ? " OR " . $where : "");
		}

		return $this->db->query("SELECT o.`order_id`, o.`firstname`, o.`lastname`, o.`total`, o.`currency_code`, o.`currency_value`, o.`date_added`, os.`name` AS `status` FROM `" . DB_PREFIX . "order` o LEFT JOIN `" . DB_PREFIX . "order_status` os ON (os.`order_status_id` = o.`order_status_id` AND os.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE o.`order_status_id` > '0' AND (" . $where . ") ORDER BY (o.`order_id` = '" . (int)$text . "') DESC, o.`order_id` DESC LIMIT " . (int)$limit)->rows;
	}

	public function getCustomers(string $text, int $limit): array {
		$like = $this->like($text);

		return $this->db->query("SELECT `customer_id`, `firstname`, `lastname`, `email`, `status` FROM `" . DB_PREFIX . "customer` WHERE CONCAT(`firstname`, ' ', `lastname`) LIKE " . $like . " OR `email` LIKE " . $like . " OR `telephone` LIKE " . $like . " ORDER BY `date_added` DESC LIMIT " . (int)$limit)->rows;
	}

	public function getProducts(string $text, int $limit): array {
		$like = $this->like($text);

		return $this->db->query("SELECT p.`product_id`, pd.`name`, p.`model`, p.`quantity`, p.`status` FROM `" . DB_PREFIX . "product` p LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = p.`product_id` AND pd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE p.`master_id` = '0' AND (pd.`name` LIKE " . $like . " OR p.`model` LIKE " . $like . " OR EXISTS (SELECT 1 FROM `" . DB_PREFIX . "product_code` pc WHERE pc.`product_id` = p.`product_id` AND pc.`value` LIKE " . $like . ")) ORDER BY (pd.`name` LIKE '" . $this->db->escape(addcslashes($text, '%_\\')) . "%') DESC, pd.`name` ASC LIMIT " . (int)$limit)->rows;
	}

	public function getCategories(string $text, int $limit): array {
		return $this->db->query("SELECT c.`category_id`, cd.`name`, c.`status` FROM `" . DB_PREFIX . "category` c LEFT JOIN `" . DB_PREFIX . "category_description` cd ON (cd.`category_id` = c.`category_id` AND cd.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE cd.`name` LIKE " . $this->like($text) . " ORDER BY cd.`name` ASC LIMIT " . (int)$limit)->rows;
	}

	public function getCoupons(string $text, int $limit): array {
		$like = $this->like($text);

		return $this->db->query("SELECT `coupon_id`, `name`, `code`, `status` FROM `" . DB_PREFIX . "coupon` WHERE `name` LIKE " . $like . " OR `code` LIKE " . $like . " ORDER BY `coupon_id` DESC LIMIT " . (int)$limit)->rows;
	}

	public function getInformations(string $text, int $limit): array {
		return $this->db->query("SELECT i.`information_id`, id.`title`, i.`status` FROM `" . DB_PREFIX . "information` i LEFT JOIN `" . DB_PREFIX . "information_description` id ON (id.`information_id` = i.`information_id` AND id.`language_id` = '" . (int)$this->config->get('config_language_id') . "') WHERE id.`title` LIKE " . $this->like($text) . " ORDER BY id.`title` ASC LIMIT " . (int)$limit)->rows;
	}
}

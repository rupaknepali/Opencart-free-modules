<?php
namespace Opencart\Catalog\Model\Extension\Productship\Shipping;
/**
 * Per-Product Shipping: adds up the shipping cost of every product in the cart. Per product, the first unit
 * costs `cost` and every further unit `additional` (or `cost` again when that is empty). Products without
 * their own cost use the master product's cost (for variants), else the default cost for every unit.
 */
class Productship extends \Opencart\System\Engine\Model {
	public function getQuote(array $address): array {
		$this->load->language('extension/productship/shipping/productship');

		$geo_zone_id = (int)$this->config->get('shipping_productship_geo_zone_id');

		if ($geo_zone_id) {
			$this->load->model('localisation/geo_zone');

			if (!$this->model_localisation_geo_zone->getGeoZone($geo_zone_id, (int)$address['country_id'], (int)$address['zone_id'])) {
				return [];
			}
		}

		$cost = $this->getCost($this->cart->getProducts());

		if ($cost === null) {
			return [];
		}

		$free = (float)$this->config->get('shipping_productship_free');

		$is_free = $free > 0 && $this->cart->getSubTotal() >= $free;

		if ($is_free) {
			$cost = 0.0;
		}

		$tax_class_id = (int)$this->config->get('shipping_productship_tax_class_id');

		$quote_data['productship'] = [
			'code'         => 'productship.productship',
			'name'         => $this->language->get($is_free ? 'text_free' : 'text_description'),
			'cost'         => $cost,
			'tax_class_id' => $tax_class_id,
			'text'         => $this->currency->format($this->tax->calculate($cost, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency'])
		];

		return [
			'code'       => 'productship',
			'name'       => $this->language->get('heading_title'),
			'quote'      => $quote_data,
			'sort_order' => (int)$this->config->get('shipping_productship_sort_order'),
			'error'      => false
		];
	}

	/**
	 * The shipping cost of these cart products in the default currency, or null if none of them ships.
	 */
	public function getCost(array $products): ?float {
		$quantities = [];
		$masters = [];

		// The same product with different options counts as one product: one first unit, the rest extra.
		foreach ($products as $product) {
			if (!$product['shipping']) {
				continue;
			}

			$product_id = (int)$product['product_id'];

			$quantities[$product_id] = ($quantities[$product_id] ?? 0) + (int)$product['quantity'];

			if (!empty($product['master_id'])) {
				$masters[$product_id] = (int)$product['master_id'];
			}
		}

		if (!$quantities) {
			return null;
		}

		$ids = array_unique(array_merge(array_keys($quantities), array_values($masters)));

		$rows = [];

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "productship` WHERE `product_id` IN (" . implode(',', array_map('intval', $ids)) . ")")->rows as $row) {
			$rows[(int)$row['product_id']] = $row;
		}

		$default = (float)$this->config->get('shipping_productship_default');

		$total = (float)$this->config->get('shipping_productship_handling');

		foreach ($quantities as $product_id => $quantity) {
			$row = $rows[$product_id] ?? (isset($masters[$product_id]) ? ($rows[$masters[$product_id]] ?? []) : []);

			if ($row) {
				$first = (float)$row['cost'];
				$extra = $row['additional'] === null ? $first : (float)$row['additional'];

				$total += $first + ($quantity - 1) * $extra;
			} else {
				$total += $default * $quantity;
			}
		}

		return round($total, 4);
	}
}

<?php
/**
 * Per-Product Shipping for OpenCart 3: adds up the shipping cost of every product in the cart. Per product, the first unit
 * costs `cost` and every further unit `additional` (or `cost` again when that is empty). Products without
 * their own cost use the default cost for every unit.
 */
class ModelExtensionShippingProductship extends Model {
	public function getQuote($address) {
		$this->load->language('extension/shipping/productship');

		$geo_zone_id = (int)$this->config->get('shipping_productship_geo_zone_id');

		// OpenCart 3 has no geo zone model in the catalog; the core shipping methods query the table the same way.
		if ($geo_zone_id) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . (int)$geo_zone_id . "' AND `country_id` = '" . (int)$address['country_id'] . "' AND (`zone_id` = '" . (int)$address['zone_id'] . "' OR `zone_id` = '0')");

			if (!$query->num_rows) {
				return array();
			}
		}

		$cost = $this->getCost($this->cart->getProducts());

		if ($cost === null) {
			return array();
		}

		$free = (float)$this->config->get('shipping_productship_free');

		$is_free = $free > 0 && $this->cart->getSubTotal() >= $free;

		if ($is_free) {
			$cost = 0.0;
		}

		$tax_class_id = (int)$this->config->get('shipping_productship_tax_class_id');

		$quote_data = array();

		$quote_data['productship'] = array(
			'code'         => 'productship.productship',
			'title'        => $this->language->get($is_free ? 'text_free' : 'text_description'),
			'cost'         => $cost,
			'tax_class_id' => $tax_class_id,
			'text'         => $this->currency->format($this->tax->calculate($cost, $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency'])
		);

		return array(
			'code'       => 'productship',
			'title'      => $this->language->get('heading_title'),
			'quote'      => $quote_data,
			'sort_order' => (int)$this->config->get('shipping_productship_sort_order'),
			'error'      => false
		);
	}

	/**
	 * The shipping cost of these cart products in the default currency, or null if none of them ships.
	 */
	public function getCost(array $products): ?float {
		$quantities = array();

		// The same product with different options counts as one product: one first unit, the rest extra.
		foreach ($products as $product) {
			if (!$product['shipping']) {
				continue;
			}

			$product_id = (int)$product['product_id'];

			$quantities[$product_id] = (isset($quantities[$product_id]) ? $quantities[$product_id] : 0) + (int)$product['quantity'];
		}

		if (!$quantities) {
			return null;
		}

		$rows = array();

		foreach ($this->db->query("SELECT * FROM `" . DB_PREFIX . "productship` WHERE `product_id` IN (" . implode(',', array_map('intval', array_keys($quantities))) . ")")->rows as $row) {
			$rows[(int)$row['product_id']] = $row;
		}

		$default = (float)$this->config->get('shipping_productship_default');

		$total = (float)$this->config->get('shipping_productship_handling');

		foreach ($quantities as $product_id => $quantity) {
			if (isset($rows[$product_id])) {
				$row = $rows[$product_id];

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

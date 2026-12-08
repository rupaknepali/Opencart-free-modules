<?php
require_once(DIR_SYSTEM . 'library/primemember/membership.php');
/**
 * Prime member shipping: offered only to customers with an active Prime membership.
 */
class ModelExtensionShippingPrimemember extends Model {
	public function getQuote($address) {
		$membership = new \Primemember\Membership($this->registry);

		if (!$membership->isActive((int)$this->customer->getId())) {
			return array();
		}

		$geo_zone_id = (int)$this->config->get('shipping_primemember_geo_zone_id');

		if ($geo_zone_id) {
			$query = $this->db->query("SELECT * FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `geo_zone_id` = '" . $geo_zone_id . "' AND `country_id` = '" . (int)(isset($address['country_id']) ? $address['country_id'] : 0) . "' AND (`zone_id` = '" . (int)(isset($address['zone_id']) ? $address['zone_id'] : 0) . "' OR `zone_id` = '0')");

			if (!$query->num_rows) {
				return array();
			}
		}

		// The row with the highest "subtotal from" the cart reaches.
		$subtotal = (float)$this->cart->getSubTotal();
		$cost = null;

		foreach ((array)$this->config->get('shipping_primemember_rates') as $rate) {
			if ($subtotal >= (float)$rate['min'] && ($cost === null || (float)$rate['min'] >= $cost['min'])) {
				$cost = array('min' => (float)$rate['min'], 'cost' => (float)$rate['cost']);
			}
		}

		if ($cost === null) {
			return array();
		}

		$this->load->language('extension/shipping/primemember');

		$tax_class_id = (int)$this->config->get('shipping_primemember_tax_class_id');
		$title = html_entity_decode((string)$this->config->get('shipping_primemember_title'), ENT_QUOTES, 'UTF-8');

		if ($title === '') {
			$title = $this->language->get('heading_title');
		}

		return array(
			'code'       => 'primemember',
			'title'      => $title,
			'quote'      => array(
				'primemember' => array(
					'code'         => 'primemember.primemember',
					'title'        => $title,
					'cost'         => $cost['cost'],
					'tax_class_id' => $tax_class_id,
					'text'         => $cost['cost'] > 0 ? $this->currency->format($this->tax->calculate($cost['cost'], $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']) : $this->language->get('text_free')
				)
			),
			'sort_order' => (int)$this->config->get('shipping_primemember_sort_order'),
			'error'      => false
		);
	}
}

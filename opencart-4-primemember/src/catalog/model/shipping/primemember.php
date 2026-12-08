<?php
namespace Opencart\Catalog\Model\Extension\Primemember\Shipping;
use Opencart\System\Library\Extension\Primemember\Membership;
/**
 * Prime member shipping: offered only to customers with an active Prime membership.
 */
class Primemember extends \Opencart\System\Engine\Model {
	public function getQuote(array $address): array {
		if (!(new Membership($this->registry))->isActive((int)$this->customer->getId())) {
			return [];
		}

		$geo_zone_id = (int)$this->config->get('shipping_primemember_geo_zone_id');

		if ($geo_zone_id) {
			$this->load->model('localisation/geo_zone');

			if (!$this->model_localisation_geo_zone->getGeoZone($geo_zone_id, (int)($address['country_id'] ?? 0), (int)($address['zone_id'] ?? 0))) {
				return [];
			}
		}

		// The row with the highest "subtotal from" the cart reaches.
		$subtotal = (float)$this->cart->getSubTotal();
		$cost = null;

		foreach ((array)$this->config->get('shipping_primemember_rates') as $rate) {
			if ($subtotal >= (float)$rate['min'] && ($cost === null || (float)$rate['min'] >= $cost['min'])) {
				$cost = ['min' => (float)$rate['min'], 'cost' => (float)$rate['cost']];
			}
		}

		if ($cost === null) {
			return [];
		}

		$this->load->language('extension/primemember/shipping/primemember');

		$tax_class_id = (int)$this->config->get('shipping_primemember_tax_class_id');
		$title = html_entity_decode((string)$this->config->get('shipping_primemember_title'), ENT_QUOTES, 'UTF-8') ?: $this->language->get('heading_title');

		return [
			'code'       => 'primemember',
			'name'       => $title,
			'quote'      => [
				'primemember' => [
					'code'         => 'primemember.primemember',
					'name'         => $title,
					'cost'         => $cost['cost'],
					'tax_class_id' => $tax_class_id,
					'text'         => $cost['cost'] > 0 ? $this->currency->format($this->tax->calculate($cost['cost'], $tax_class_id, $this->config->get('config_tax')), $this->session->data['currency']) : $this->language->get('text_free')
				]
			],
			'sort_order' => (int)$this->config->get('shipping_primemember_sort_order'),
			'error'      => false
		];
	}
}

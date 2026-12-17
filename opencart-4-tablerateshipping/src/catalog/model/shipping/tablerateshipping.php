<?php
namespace Opencart\Catalog\Model\Extension\Tablerateshipping\Shipping;
/**
 * TableRateShipping Catalog Model (OC4 getQuote): matches Geo Zone, cart weight, subtotal, and quantity.
 */
class Tablerateshipping extends \Opencart\System\Engine\Model {
	public function getQuote(array $address): array {
		if (!(int)$this->config->get('shipping_tablerateshipping_status')) {
			return [];
		}

		$countryId = (int)($address['country_id'] ?? 0);
		$zoneId = (int)($address['zone_id'] ?? 0);
		$geoZones = [0];
		$gzRows = $this->db->query("SELECT DISTINCT `geo_zone_id` FROM `" . DB_PREFIX . "zone_to_geo_zone` WHERE `country_id` = '" . $countryId . "' AND (`zone_id` = '" . $zoneId . "' OR `zone_id` = '0')")->rows;
		foreach ($gzRows as $gz) {
			$geoZones[] = (int)$gz['geo_zone_id'];
		}

		$weight = (float)$this->cart->getWeight();
		$subtotal = (float)$this->cart->getSubTotal();
		$qty = (int)$this->cart->countProducts();

		$sql = "SELECT * FROM `" . DB_PREFIX . "tablerateshipping_rate`
			WHERE `status` = '1'
			AND `geo_zone_id` IN (" . implode(',', array_unique($geoZones)) . ")
			AND `weight_min` <= '" . $weight . "'
			AND (`weight_max` <= '0' OR `weight_max` >= '" . $weight . "')
			AND `subtotal_min` <= '" . $subtotal . "'
			AND (`subtotal_max` <= '0' OR `subtotal_max` >= '" . $subtotal . "')
			AND `qty_min` <= '" . $qty . "'
			AND (`qty_max` <= '0' OR `qty_max` >= '" . $qty . "')
			ORDER BY `cost` ASC, `rate_id` ASC";

		$rows = $this->db->query($sql)->rows;
		if (!$rows) {
			return [];
		}

		$mode = (string)$this->config->get('shipping_tablerateshipping_mode');
		if ($mode === 'cheapest') {
			$rows = [$rows[0]];
		}

		$taxClassId = (int)$this->config->get('shipping_tablerateshipping_tax_class_id');
		$quoteData = [];
		foreach ($rows as $r) {
			$code = 'rate_' . (int)$r['rate_id'];
			$cost = (float)$r['cost'];
			$quoteData[$code] = [
				'code'         => 'tablerateshipping.' . $code,
				'name'         => (string)$r['title'],
				'cost'         => $cost,
				'tax_class_id' => $taxClassId,
				'text'         => $this->currency->format($this->tax->calculate($cost, $taxClassId, $this->config->get('config_tax')), $this->session->data['currency'])
			];
		}

		$this->load->language('extension/tablerateshipping/shipping/tablerateshipping');

		return [
			'code'       => 'tablerateshipping',
			'name'       => $this->language->get('heading_title'),
			'quote'      => $quoteData,
			'sort_order' => (int)$this->config->get('shipping_tablerateshipping_sort_order'),
			'error'      => false
		];
	}
}

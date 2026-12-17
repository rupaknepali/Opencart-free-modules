<?php
namespace Opencart\Catalog\Model\Extension\Orderbump\Total;

class Orderbump extends \Opencart\System\Engine\Model {
	public function getActiveOffers(): array {
		$check = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "orderbump_offer'");
		if (!$check->num_rows) {
			return [];
		}
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "orderbump_offer` WHERE `status` = 1 ORDER BY `sort_order` ASC, `offer_id` ASC")->rows;
	}

	public function recordImpression(int $offer_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "orderbump_offer` SET `impressions` = `impressions` + 1 WHERE `offer_id` = '" . $offer_id . "'");
	}

	public function recordAdd(int $offer_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "orderbump_offer` SET `adds` = `adds` + 1 WHERE `offer_id` = '" . $offer_id . "'");
	}

	public function recordOrder(int $offer_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "orderbump_offer` SET `orders_count` = `orders_count` + 1 WHERE `offer_id` = '" . $offer_id . "'");
	}

	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!$this->config->get('total_orderbump_status') || empty($this->session->data['orderbump_added']) || !$this->cart->hasProducts()) {
			return;
		}

		$this->load->language('extension/orderbump/total/orderbump', 'orderbump');
		$cart_products = [];
		foreach ($this->cart->getProducts() as $p) {
			$cart_products[(int)$p['product_id']] = $p;
		}

		$offers = [];
		foreach ($this->getActiveOffers() as $row) {
			$offers[(int)$row['offer_id']] = $row;
		}

		$discount_total = 0.0;
		foreach ((array)$this->session->data['orderbump_added'] as $offer_id => $product_id) {
			$offer_id = (int)$offer_id;
			$product_id = (int)$product_id;
			if (!isset($offers[$offer_id], $cart_products[$product_id])) {
				continue;
			}
			$offer = $offers[$offer_id];
			$prod = $cart_products[$product_id];
			$unit_price = (float)$prod['price'];
			$off = 0.0;
			if ($offer['discount_type'] === 'P') {
				$off = $unit_price * ((float)$offer['discount_val'] / 100.0);
			} elseif ($offer['discount_type'] === 'F') {
				$off = min($unit_price, (float)$offer['discount_val']);
			}
			if ($off > 0 && !empty($prod['tax_class_id'])) {
				foreach ($this->tax->getRates($off, (int)$prod['tax_class_id']) as $tax_rate) {
					if ($tax_rate['type'] == 'P') {
						$tid = (int)$tax_rate['tax_rate_id'];
						$taxes[$tid] = ($taxes[$tid] ?? 0.0) - (float)$tax_rate['amount'];
					}
				}
			}
			$discount_total += $off;
		}

		$discount_total = min($total, round($discount_total, 4));
		if ($discount_total > 0) {
			$totals[] = [
				'extension'  => 'orderbump',
				'code'       => 'orderbump',
				'title'      => $this->language->get('orderbump_text_total'),
				'value'      => -$discount_total,
				'sort_order' => (int)$this->config->get('total_orderbump_sort_order')
			];
			$total -= $discount_total;
		}
	}
}

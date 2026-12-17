<?php
namespace Opencart\Catalog\Model\Extension\Buyxgety\Total;

class Buyxgety extends \Opencart\System\Engine\Model {
	public function getActiveRules(): array {
		$check = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "buyxgety_rule'");
		if (!$check->num_rows) {
			return [];
		}

		$today = date('Y-m-d');
		$group_id = (int)$this->config->get('config_customer_group_id');
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "buyxgety_rule` WHERE `status` = 1 ORDER BY `sort_order` ASC, `rule_id` ASC")->rows;

		$active = [];
		foreach ($rows as $row) {
			if ($row['date_start'] !== '' && $today < $row['date_start']) {
				continue;
			}
			if ($row['date_end'] !== '' && $today > $row['date_end']) {
				continue;
			}
			$groups = array_filter(array_map('intval', explode(',', (string)$row['customer_groups'])));
			if ($groups && !in_array($group_id, $groups, true)) {
				continue;
			}
			$active[] = $row;
		}

		return $active;
	}

	private function productCategories(int $product_id): array {
		$rows = $this->db->query("SELECT `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . $product_id . "'")->rows;
		return array_map(fn($r) => (int)$r['category_id'], $rows);
	}

	public function evaluateCart(): array {
		$rules = $this->getActiveRules();
		if (!$rules || !$this->cart->hasProducts()) {
			return ['applied' => [], 'hints' => []];
		}

		$products = $this->cart->getProducts();
		$applied = [];
		$hints = [];

		foreach ($rules as $rule) {
			$pids = array_filter(array_map('intval', explode(',', (string)$rule['product_ids'])));
			$cids = array_filter(array_map('intval', explode(',', (string)$rule['category_ids'])));

			$matching_units = [];
			$total_qty = 0;

			foreach ($products as $prod) {
				$pid = (int)$prod['product_id'];
				$match = (!$pids && !$cids);
				if (!$match && in_array($pid, $pids, true)) {
					$match = true;
				}
				if (!$match && $cids) {
					$pcats = $this->productCategories($pid);
					if (array_intersect($cids, $pcats)) {
						$match = true;
					}
				}
				if ($match) {
					$qty = max(1, (int)$prod['quantity']);
					$unit_price = (float)$prod['price'];
					$total_qty += $qty;
					for ($i = 0; $i < $qty; $i++) {
						$matching_units[] = [
							'price'        => $unit_price,
							'tax_class_id' => (int)$prod['tax_class_id']
						];
					}
				}
			}

			if (!$matching_units) {
				continue;
			}

			// Discount lowest-priced units first in BOGO so the store margin is protected.
			usort($matching_units, fn($a, $b) => $a['price'] <=> $b['price']);

			$buy = max(1, (int)$rule['buy_qty']);
			$get = max(1, (int)$rule['get_qty']);
			$dtype = $rule['discount_type'] === 'F' ? 'F' : 'P';
			$dval = (float)$rule['discount_val'];
			$discount = 0.0;
			$tax_hits = [];

			if ($rule['mode'] === 'tier') {
				if ($total_qty >= $buy) {
					foreach ($matching_units as $u) {
						$off = $dtype === 'P' ? ($u['price'] * ($dval / 100.0)) : min($u['price'], $dval);
						$discount += $off;
						if ($off > 0 && $u['tax_class_id']) {
							$tax_hits[] = ['amount' => $off, 'tax_class_id' => $u['tax_class_id']];
						}
					}
				} else {
					$need = $buy - $total_qty;
					$hints[] = sprintf('Add %d more qualifying item(s) to unlock %s!', $need, $rule['name']);
				}
			} else {
				$bundle_size = $buy + $get;
				$bundles = intdiv($total_qty, $bundle_size);
				if ($bundles > 0) {
					$discounted_count = $bundles * $get;
					for ($idx = 0; $idx < $discounted_count && $idx < count($matching_units); $idx++) {
						$u = $matching_units[$idx];
						$off = $dtype === 'P' ? ($u['price'] * ($dval / 100.0)) : min($u['price'], $dval);
						$discount += $off;
						if ($off > 0 && $u['tax_class_id']) {
							$tax_hits[] = ['amount' => $off, 'tax_class_id' => $u['tax_class_id']];
						}
					}
				} else {
					$rem = $bundle_size - ($total_qty % $bundle_size);
					if ($rem > 0 && $rem <= $buy + $get) {
						$hints[] = sprintf('Add %d more qualifying item(s) for "%s"!', $rem, $rule['name']);
					}
				}
			}

			if ($discount > 0.0) {
				$applied[] = [
					'rule_id'  => (int)$rule['rule_id'],
					'name'     => $rule['name'],
					'discount' => round($discount, 4),
					'tax_hits' => $tax_hits
				];
			}
		}

		return ['applied' => $applied, 'hints' => $hints];
	}

	public function getProductRules(int $product_id): array {
		$rules = $this->getActiveRules();
		if (!$rules) {
			return [];
		}
		$pcats = $this->productCategories($product_id);
		$matched = [];
		foreach ($rules as $rule) {
			$pids = array_filter(array_map('intval', explode(',', (string)$rule['product_ids'])));
			$cids = array_filter(array_map('intval', explode(',', (string)$rule['category_ids'])));
			if ((!$pids && !$cids) || in_array($product_id, $pids, true) || array_intersect($cids, $pcats)) {
				$matched[] = $rule;
			}
		}
		return $matched;
	}

	public function getTotal(array &$totals, array &$taxes, float &$total): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->cart->hasProducts()) {
			return;
		}

		$eval = $this->evaluateCart();
		if (empty($eval['applied'])) {
			return;
		}

		$this->load->language('extension/buyxgety/total/buyxgety', 'buyxgety');
		$tax_adjust = (bool)$this->config->get('total_buyxgety_tax_adjust');
		$sort = (int)$this->config->get('total_buyxgety_sort_order');

		foreach ($eval['applied'] as $item) {
			$discount = min($total, (float)$item['discount']);
			if ($discount <= 0) {
				continue;
			}

			if ($tax_adjust) {
				foreach ($item['tax_hits'] as $hit) {
					foreach ($this->tax->getRates($hit['amount'], $hit['tax_class_id']) as $tax_rate) {
						if ($tax_rate['type'] == 'P') {
							$tid = (int)$tax_rate['tax_rate_id'];
							$taxes[$tid] = ($taxes[$tid] ?? 0.0) - (float)$tax_rate['amount'];
						}
					}
				}
			}

			$totals[] = [
				'extension'  => 'buyxgety',
				'code'       => 'buyxgety',
				'title'      => sprintf($this->language->get('buyxgety_text_total'), $item['name']),
				'value'      => -$discount,
				'sort_order' => $sort
			];
			$total -= $discount;
		}
	}
}

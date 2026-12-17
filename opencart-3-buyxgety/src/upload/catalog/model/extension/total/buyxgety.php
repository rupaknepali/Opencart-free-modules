<?php
class ModelExtensionTotalBuyxgety extends Model {
	public function getActiveRules(): array {
		$check = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "buyxgety_rule'");
		if (!$check->num_rows) {
			return array();
		}
		$today = date('Y-m-d');
		$group_id = (int)$this->config->get('config_customer_group_id');
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "buyxgety_rule` WHERE `status` = 1 ORDER BY `sort_order` ASC, `rule_id` ASC")->rows;

		$active = array();
		foreach ($rows as $row) {
			if ($row['date_start'] !== '' && $today < $row['date_start']) continue;
			if ($row['date_end'] !== '' && $today > $row['date_end']) continue;
			$groups = array_filter(array_map('intval', explode(',', (string)$row['customer_groups'])));
			if ($groups && !in_array($group_id, $groups, true)) continue;
			$active[] = $row;
		}
		return $active;
	}

	private function productCategories(int $product_id): array {
		$rows = $this->db->query("SELECT `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` = '" . $product_id . "'")->rows;
		$ids = array();
		foreach ($rows as $r) $ids[] = (int)$r['category_id'];
		return $ids;
	}

	public function evaluateCart(): array {
		$rules = $this->getActiveRules();
		if (!$rules || !$this->cart->hasProducts()) {
			return array('applied' => array(), 'hints' => array());
		}

		$products = $this->cart->getProducts();
		$applied = array();
		$hints = array();

		foreach ($rules as $rule) {
			$pids = array_filter(array_map('intval', explode(',', (string)$rule['product_ids'])));
			$cids = array_filter(array_map('intval', explode(',', (string)$rule['category_ids'])));
			$matching_units = array();
			$total_qty = 0;

			foreach ($products as $prod) {
				$pid = (int)$prod['product_id'];
				$match = (!$pids && !$cids);
				if (!$match && in_array($pid, $pids, true)) $match = true;
				if (!$match && $cids && array_intersect($cids, $this->productCategories($pid))) $match = true;
				if ($match) {
					$qty = max(1, (int)$prod['quantity']);
					$total_qty += $qty;
					for ($i = 0; $i < $qty; $i++) {
						$matching_units[] = array('price' => (float)$prod['price'], 'tax_class_id' => (int)$prod['tax_class_id']);
					}
				}
			}

			if (!$matching_units) continue;
			usort($matching_units, function ($a, $b) { return $a['price'] <=> $b['price']; });

			$buy = max(1, (int)$rule['buy_qty']);
			$get = max(1, (int)$rule['get_qty']);
			$dtype = $rule['discount_type'] === 'F' ? 'F' : 'P';
			$dval = (float)$rule['discount_val'];
			$discount = 0.0;
			$tax_hits = array();

			if ($rule['mode'] === 'tier') {
				if ($total_qty >= $buy) {
					foreach ($matching_units as $u) {
						$off = $dtype === 'P' ? ($u['price'] * ($dval / 100.0)) : min($u['price'], $dval);
						$discount += $off;
						if ($off > 0 && $u['tax_class_id']) $tax_hits[] = array('amount' => $off, 'tax_class_id' => $u['tax_class_id']);
					}
				} else {
					$hints[] = sprintf('Add %d more qualifying item(s) to unlock %s!', $buy - $total_qty, $rule['name']);
				}
			} else {
				$bundle = $buy + $get;
				$bundles = intdiv($total_qty, $bundle);
				if ($bundles > 0) {
					$cnt = $bundles * $get;
					for ($idx = 0; $idx < $cnt && $idx < count($matching_units); $idx++) {
						$u = $matching_units[$idx];
						$off = $dtype === 'P' ? ($u['price'] * ($dval / 100.0)) : min($u['price'], $dval);
						$discount += $off;
						if ($off > 0 && $u['tax_class_id']) $tax_hits[] = array('amount' => $off, 'tax_class_id' => $u['tax_class_id']);
					}
				} else {
					$rem = $bundle - ($total_qty % $bundle);
					if ($rem > 0 && $rem <= $bundle) {
						$hints[] = sprintf('Add %d more qualifying item(s) for "%s"!', $rem, $rule['name']);
					}
				}
			}

			if ($discount > 0.0) {
				$applied[] = array('rule_id' => (int)$rule['rule_id'], 'name' => $rule['name'], 'discount' => round($discount, 4), 'tax_hits' => $tax_hits);
			}
		}

		return array('applied' => $applied, 'hints' => $hints);
	}

	public function getProductRules(int $product_id): array {
		$rules = $this->getActiveRules();
		if (!$rules) return array();
		$pcats = $this->productCategories($product_id);
		$matched = array();
		foreach ($rules as $rule) {
			$pids = array_filter(array_map('intval', explode(',', (string)$rule['product_ids'])));
			$cids = array_filter(array_map('intval', explode(',', (string)$rule['category_ids'])));
			if ((!$pids && !$cids) || in_array($product_id, $pids, true) || array_intersect($cids, $pcats)) {
				$matched[] = $rule;
			}
		}
		return $matched;
	}

	public function getTotal($total): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->cart->hasProducts()) {
			return;
		}
		$eval = $this->evaluateCart();
		if (empty($eval['applied'])) {
			return;
		}
		$this->load->language('extension/total/buyxgety');
		$tax_adjust = (bool)$this->config->get('total_buyxgety_tax_adjust');
		$sort = (int)$this->config->get('total_buyxgety_sort_order');

		foreach ($eval['applied'] as $item) {
			$discount = min($total['total'], (float)$item['discount']);
			if ($discount <= 0) continue;
			if ($tax_adjust) {
				foreach ($item['tax_hits'] as $hit) {
					foreach ($this->tax->getRates($hit['amount'], $hit['tax_class_id']) as $tax_rate) {
						if ($tax_rate['type'] == 'P') {
							$tid = (int)$tax_rate['tax_rate_id'];
							$total['taxes'][$tid] = ($total['taxes'][$tid] ?? 0.0) - (float)$tax_rate['amount'];
						}
					}
				}
			}
			$total['totals'][] = array(
				'code'       => 'buyxgety',
				'title'      => sprintf($this->language->get('text_total'), $item['name']),
				'value'      => -$discount,
				'sort_order' => $sort
			);
			$total['total'] -= $discount;
		}
	}
}

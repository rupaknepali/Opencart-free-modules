<?php
class ControllerExtensionCheckoutOrderbump extends Controller {
	public function confirmView(&$route, &$data, &$output): void {
		if (!$this->config->get('total_orderbump_status') || !$this->cart->hasProducts()) {
			return;
		}
		if (($pos = strpos($output, '<div class="table-responsive">')) === false) {
			return;
		}

		$this->load->model('extension/total/orderbump');
		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		$subtotal = (float)$this->cart->getSubTotal();
		$in_cart = array();
		foreach ($this->cart->getProducts() as $p) $in_cart[(int)$p['product_id']] = (int)$p['cart_id'];

		$added_map = (array)($this->session->data['orderbump_added'] ?? array());
		$max_show = max(1, (int)$this->config->get('total_orderbump_max_show') ?: 2);
		$cards = array();

		foreach ($this->model_extension_total_orderbump->getActiveOffers() as $row) {
			if (count($cards) >= $max_show) break;
			$pid = (int)$row['product_id'];
			$oid = (int)$row['offer_id'];
			$is_added = !empty($added_map[$oid]) && isset($in_cart[$pid]);
			if (!$is_added && ($subtotal < (float)$row['min_subtotal'] || isset($in_cart[$pid]))) continue;

			$prod = $this->model_catalog_product->getProduct($pid);
			if (!$prod) continue;

			$base_price = (float)($prod['special'] ?: $prod['price']);
			$bump_price = $base_price;
			if ($row['discount_type'] === 'P') $bump_price = max(0, $base_price * (1 - ((float)$row['discount_val'] / 100.0)));
			elseif ($row['discount_type'] === 'F') $bump_price = max(0, $base_price - (float)$row['discount_val']);

			$tax_base = $this->tax->calculate($base_price, (int)$prod['tax_class_id'], $this->config->get('config_tax'));
			$tax_bump = $this->tax->calculate($bump_price, (int)$prod['tax_class_id'], $this->config->get('config_tax'));

			if (!$is_added && empty($this->session->data['orderbump_seen'][$oid])) {
				$this->model_extension_total_orderbump->recordImpression($oid);
				$this->session->data['orderbump_seen'][$oid] = 1;
			}

			$cards[] = array(
				'offer_id'   => $oid,
				'title'      => $row['title'],
				'badge_text' => $row['badge_text'],
				'pitch'      => $row['pitch'],
				'thumb'      => $prod['image'] ? $this->model_tool_image->resize($prod['image'], 52, 52) : '',
				'orig_price' => $this->currency->format($tax_base, $this->session->data['currency']),
				'bump_price' => $this->currency->format($tax_bump, $this->session->data['currency']),
				'discounted' => $bump_price < $base_price,
				'is_added'   => $is_added
			);
		}

		if (!$cards) return;
		$view = $this->load->view('extension/checkout/orderbump', array(
			'cards'      => $cards,
			'toggle_url' => $this->url->link('extension/checkout/orderbump/toggle', '', true)
		));
		$output = substr_replace($output, $view, $pos, 0);
	}

	public function toggle(): void {
		$json = array();
		$offer_id = (int)($this->request->post['offer_id'] ?? 0);
		$add = !empty($this->request->post['add']);
		$this->load->model('extension/total/orderbump');
		$offer = null;
		foreach ($this->model_extension_total_orderbump->getActiveOffers() as $row) {
			if ((int)$row['offer_id'] === $offer_id) { $offer = $row; break; }
		}
		if ($offer) {
			$pid = (int)$offer['product_id'];
			if ($add) {
				$this->cart->add($pid, 1);
				$this->session->data['orderbump_added'][$offer_id] = $pid;
				$this->model_extension_total_orderbump->recordAdd($offer_id);
			} else {
				foreach ($this->cart->getProducts() as $p) {
					if ((int)$p['product_id'] === $pid) $this->cart->remove((int)$p['cart_id']);
				}
				unset($this->session->data['orderbump_added'][$offer_id]);
			}
			$json['success'] = true;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addOrder(&$route, &$args, &$output): void {
		if (!empty($this->session->data['orderbump_added']) && (int)$output > 0) {
			$this->load->model('extension/total/orderbump');
			foreach (array_keys((array)$this->session->data['orderbump_added']) as $oid) {
				$this->model_extension_total_orderbump->recordOrder((int)$oid);
			}
		}
	}

	public function success(&$route, &$args): void {
		unset($this->session->data['orderbump_added'], $this->session->data['orderbump_seen']);
	}
}

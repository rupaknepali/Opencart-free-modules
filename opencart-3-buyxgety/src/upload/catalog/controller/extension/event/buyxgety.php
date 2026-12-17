<?php
class ControllerExtensionEventBuyxgety extends Controller {
	public function cartView(&$route, &$data, &$output): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->config->get('total_buyxgety_show_cart_bar') || !$this->cart->hasProducts()) {
			return;
		}
		$this->load->model('extension/total/buyxgety');
		$eval = $this->model_extension_total_buyxgety->evaluateCart();

		$msgs = array();
		foreach ($eval['applied'] as $a) {
			$formatted = $this->currency->format((float)$a['discount'], $this->session->data['currency']);
			$msgs[] = '<div class="alert alert-success"><i class="fa fa-tags"></i> <strong>' . htmlspecialchars($a['name']) . '</strong> applied &mdash; you saved <strong>' . htmlspecialchars($formatted) . '</strong>!</div>';
		}
		foreach ($eval['hints'] as $h) {
			$msgs[] = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> ' . htmlspecialchars($h) . '</div>';
		}
		if ($msgs && ($pos = strpos($output, '<form')) !== false) {
			$output = substr_replace($output, implode("\n", $msgs) . "\n", $pos, 0);
		}
	}

	public function productView(&$route, &$data, &$output): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->config->get('total_buyxgety_show_product')) {
			return;
		}
		$product_id = (int)($data['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if (!$product_id) return;

		$this->load->model('extension/total/buyxgety');
		$rules = $this->model_extension_total_buyxgety->getProductRules($product_id);
		if (!$rules) return;

		$lines = array();
		foreach ($rules as $r) {
			if ($r['mode'] === 'tier') {
				$disc = $r['discount_type'] === 'P' ? ((float)$r['discount_val'] . '% off') : ($this->currency->format((float)$r['discount_val'], $this->session->data['currency']) . ' off each');
				$lines[] = '<li><strong>' . htmlspecialchars($r['name']) . ':</strong> Buy ' . (int)$r['buy_qty'] . '+ &rarr; ' . htmlspecialchars($disc) . '</li>';
			} else {
				$disc = ((float)$r['discount_val'] >= 100 && $r['discount_type'] === 'P') ? 'FREE' : ($r['discount_type'] === 'P' ? ((float)$r['discount_val'] . '% off') : ($this->currency->format((float)$r['discount_val'], $this->session->data['currency']) . ' off'));
				$lines[] = '<li><strong>' . htmlspecialchars($r['name']) . ':</strong> Buy ' . (int)$r['buy_qty'] . ', Get ' . (int)$r['get_qty'] . ' ' . htmlspecialchars($disc) . '</li>';
			}
		}

		$banner = '<div class="alert alert-warning" id="buyxgety-product-promo"><strong><i class="fa fa-tag"></i> Bundle &amp; Volume Offer:</strong><ul style="margin:6px 0 0 18px;">' . implode('', $lines) . '</ul></div>';
		if (($pos = strpos($output, '<div id="product">')) !== false) {
			$output = substr_replace($output, $banner, $pos, 0);
		}
	}
}

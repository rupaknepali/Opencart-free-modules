<?php
namespace Opencart\Catalog\Controller\Extension\Buyxgety\Event;

class Buyxgety extends \Opencart\System\Engine\Controller {
	public function cartList(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->config->get('total_buyxgety_show_cart_bar') || !$this->cart->hasProducts()) {
			return;
		}

		$this->load->model('extension/buyxgety/total/buyxgety');
		$eval = $this->model_extension_buyxgety_total_buyxgety->evaluateCart();

		$msgs = [];
		foreach ($eval['applied'] as $a) {
			$formatted = $this->currency->format((float)$a['discount'], $this->session->data['currency']);
			$msgs[] = '<div class="alert alert-success mb-2"><i class="fa-solid fa-tags me-1"></i> <strong>' . htmlspecialchars($a['name']) . '</strong> applied &mdash; you saved <strong>' . htmlspecialchars($formatted) . '</strong>!</div>';
		}
		foreach ($eval['hints'] as $h) {
			$msgs[] = '<div class="alert alert-info mb-2"><i class="fa-solid fa-circle-info me-1"></i> ' . htmlspecialchars($h) . '</div>';
		}

		if ($msgs) {
			$output = implode("\n", $msgs) . "\n" . $output;
		}
	}

	public function productView(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('total_buyxgety_status') || !$this->config->get('total_buyxgety_show_product')) {
			return;
		}
		$product_id = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if (!$product_id) {
			return;
		}

		$this->load->model('extension/buyxgety/total/buyxgety');
		$rules = $this->model_extension_buyxgety_total_buyxgety->getProductRules($product_id);
		if (!$rules) {
			return;
		}

		$lines = [];
		foreach ($rules as $r) {
			if ($r['mode'] === 'tier') {
				$disc = $r['discount_type'] === 'P' ? ((float)$r['discount_val'] . '% off') : ($this->currency->format((float)$r['discount_val'], $this->session->data['currency']) . ' off each');
				$lines[] = '<li><strong>' . htmlspecialchars($r['name']) . ':</strong> Buy ' . (int)$r['buy_qty'] . '+ &rarr; ' . htmlspecialchars($disc) . '</li>';
			} else {
				$disc = ((float)$r['discount_val'] >= 100 && $r['discount_type'] === 'P') ? 'FREE' : ($r['discount_type'] === 'P' ? ((float)$r['discount_val'] . '% off') : ($this->currency->format((float)$r['discount_val'], $this->session->data['currency']) . ' off'));
				$lines[] = '<li><strong>' . htmlspecialchars($r['name']) . ':</strong> Buy ' . (int)$r['buy_qty'] . ', Get ' . (int)$r['get_qty'] . ' ' . htmlspecialchars($disc) . '</li>';
			}
		}

		$banner = '<div class="alert alert-warning py-2 px-3 my-2" id="buyxgety-product-promo"><strong><i class="fa-solid fa-tag me-1"></i> Bundle &amp; Volume Offer:</strong><ul class="mb-0 mt-1 ps-3">' . implode('', $lines) . '</ul></div>';
		$anchor = '<div id="product">';
		$pos = strpos($output, $anchor);
		if ($pos !== false) {
			$output = substr_replace($output, $banner, $pos, 0);
		}
	}
}

<?php
/**
 * Purchase Limit per Customer for OpenCart 3: caps how many of a product one customer can buy in a number of days.
 *
 * Checked when a product is added to the cart, when cart quantities change, on the checkout confirm step and
 * again when the payment is confirmed, so the limit can't be skipped by posting to the payment route directly.
 */
class ControllerExtensionModuleBuylimit extends Controller {
	private static $message = '';

	/**
	 * Event: catalog/controller/checkout/cart/add/before
	 */
	public function add(&$route, &$args) {
		if (!$this->config->get('module_buylimit_status')) {
			return;
		}

		$product_id = isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0;
		$quantity = isset($this->request->post['quantity']) ? max(1, (int)$this->request->post['quantity']) : 1;

		$this->load->model('extension/module/buylimit');

		$cart = $this->model_extension_module_buylimit->getCartQuantities();

		$this->stop($route, array($product_id => (isset($cart[$product_id]) ? $cart[$product_id] : 0) + $quantity), 'extension/module/buylimit/blocked');
	}

	/**
	 * Event: catalog/controller/checkout/cart/edit/before. The cart page posts every quantity at once.
	 */
	public function edit(&$route, &$args) {
		if (!$this->config->get('module_buylimit_status') || empty($this->request->post['quantity']) || !is_array($this->request->post['quantity'])) {
			return;
		}

		$this->load->model('extension/module/buylimit');

		$quantities = array();
		$raised = false;

		foreach ($this->cart->getProducts() as $product) {
			$new = isset($this->request->post['quantity'][$product['cart_id']]) ? (int)$this->request->post['quantity'][$product['cart_id']] : (int)$product['quantity'];

			// Lowering a quantity is always allowed.
			if ($new > (int)$product['quantity']) {
				$raised = true;
			}

			$quantities[$product['product_id']] = (isset($quantities[$product['product_id']]) ? $quantities[$product['product_id']] : 0) + $new;
		}

		if ($raised) {
			$this->stop($route, $quantities, 'extension/module/buylimit/blockedEdit');
		}
	}

	/**
	 * Event: every payment extension controller (a wildcard "before" event). Only "/confirm" places the order.
	 */
	public function payment(&$route, &$args) {
		if (!$this->config->get('module_buylimit_status') || substr($route, -8) != '/confirm') {
			return;
		}

		$this->load->model('extension/module/buylimit');

		$this->stop($route, $this->model_extension_module_buylimit->getCartQuantities(), 'extension/module/buylimit/blocked');
	}

	/**
	 * Event: catalog/view/checkout/confirm/before. No payment button while the cart is over a limit.
	 */
	public function confirm(&$route, &$data, &$code) {
		if (!$this->config->get('module_buylimit_status')) {
			return;
		}

		$this->load->model('extension/module/buylimit');

		$problems = $this->model_extension_module_buylimit->check($this->model_extension_module_buylimit->getCartQuantities());

		if ($problems) {
			$lines = array_map(fn($problem) => htmlspecialchars($this->describe($problem), ENT_QUOTES, 'UTF-8'), $problems);

			$data['payment'] = '<div class="alert alert-warning" id="buylimit-warning"><i class="fa fa-hand-paper-o"></i> ' . implode('<br/>', $lines) . '</div>';
		}
	}

	/**
	 * Event: catalog/view/product/product/before. Shows the limit next to the stock status.
	 */
	public function product(&$route, &$data, &$code) {
		if (!$this->config->get('module_buylimit_status') || !$this->config->get('module_buylimit_notice') || empty($data['product_id'])) {
			return;
		}

		$this->load->model('extension/module/buylimit');

		$rule = $this->model_extension_module_buylimit->getRule((int)$data['product_id']);

		if ($rule) {
			$this->load->language('extension/module/buylimit');

			$data['stock'] = (isset($data['stock']) ? $data['stock'] : '') . ' · ' . htmlspecialchars(sprintf($this->language->get('text_notice'), (int)$rule['quantity'], (int)$rule['days']), ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Event: catalog/view/product/product/after. The product page script shows cart errors only next to option
	 * fields, so add an empty "option" anchor above the Add to Cart button for the limit message.
	 */
	public function productHtml(&$route, &$data, &$output) {
		if (!$this->config->get('module_buylimit_status') || empty($data['product_id'])) {
			return;
		}

		$this->load->model('extension/module/buylimit');

		if ($this->model_extension_module_buylimit->getRule((int)$data['product_id'])) {
			$output = preg_replace('/(<button[^>]*id="button-cart")/', '<span id="input-optionbuylimit"></span>$1', $output, 1);
		}
	}

	/**
	 * The answer to a blocked add to cart or payment request.
	 */
	public function blocked() {
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('error' => array('warning' => self::$message, 'option' => array('buylimit' => self::$message)))));
	}

	/**
	 * The cart page form posts and reloads, so show the message there.
	 */
	public function blockedEdit() {
		$this->session->data['error'] = self::$message;

		$this->response->redirect($this->url->link('checkout/cart'));
	}

	private function stop(&$route, array $quantities, string $target): void {
		$problems = $this->model_extension_module_buylimit->check($quantities);

		if ($problems) {
			self::$message = implode(' ', array_map(fn($problem) => $this->describe($problem), $problems));

			$route = $target;
		}
	}

	private function describe(array $problem): string {
		$this->load->language('extension/module/buylimit');

		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct($problem['product_id']);

		$name = html_entity_decode((string)(isset($product['name']) ? $product['name'] : ''), ENT_QUOTES, 'UTF-8');

		if ($problem['bought']) {
			return sprintf($this->language->get('error_bought'), $problem['limit'], $name, $problem['days'], $problem['bought'], $problem['left']);
		}

		return sprintf($this->language->get('error_limit'), $problem['limit'], $name, $problem['days']);
	}
}

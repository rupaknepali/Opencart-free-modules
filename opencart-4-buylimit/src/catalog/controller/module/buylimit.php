<?php
namespace Opencart\Catalog\Controller\Extension\Buylimit\Module;
/**
 * Purchase Limit per Customer: caps how many of a product one customer can buy in a number of days.
 *
 * Checked when a product is added to the cart, when a cart quantity changes, on the checkout confirm step and
 * again when the payment is confirmed, so the limit can't be skipped by posting to the payment route directly.
 */
class Buylimit extends \Opencart\System\Engine\Controller {
	private static string $message = '';

	/**
	 * Event: catalog/controller/checkout/cart.add/before
	 */
	public function add(string &$route, array &$args): void {
		if (!$this->config->get('module_buylimit_status')) {
			return;
		}

		$product_id = (int)($this->request->post['product_id'] ?? 0);
		$quantity = max(1, (int)($this->request->post['quantity'] ?? 1));

		$this->load->model('extension/buylimit/module/buylimit');

		$cart = $this->model_extension_buylimit_module_buylimit->getCartQuantities();

		$this->stop($route, [$product_id => ($cart[$product_id] ?? 0) + $quantity]);
	}

	/**
	 * Event: catalog/controller/checkout/cart.edit/before
	 */
	public function edit(string &$route, array &$args): void {
		if (!$this->config->get('module_buylimit_status')) {
			return;
		}

		$key = (int)($this->request->post['key'] ?? 0);
		$quantity = (int)($this->request->post['quantity'] ?? 1);

		$this->load->model('extension/buylimit/module/buylimit');

		$cart = $this->model_extension_buylimit_module_buylimit->getCartQuantities();

		foreach ($this->cart->getProducts() as $product) {
			if ((int)$product['cart_id'] == $key) {
				$product_id = (int)$product['product_id'];

				// Lowering a quantity is always allowed.
				if ($quantity > (int)$product['quantity']) {
					$this->stop($route, [$product_id => $cart[$product_id] - (int)$product['quantity'] + $quantity]);
				}

				break;
			}
		}
	}

	/**
	 * Event: every payment extension controller (a wildcard "before" event). Only the ".confirm" call places the order.
	 */
	public function payment(string &$route, array &$args): void {
		if (!$this->config->get('module_buylimit_status') || !str_ends_with($route, '.confirm')) {
			return;
		}

		$this->load->model('extension/buylimit/module/buylimit');

		$this->stop($route, $this->model_extension_buylimit_module_buylimit->getCartQuantities());
	}

	/**
	 * Event: catalog/view/checkout/confirm/before. No payment button while the cart is over a limit.
	 */
	public function confirm(string &$route, array &$args, mixed &$code): void {
		if (!$this->config->get('module_buylimit_status')) {
			return;
		}

		$this->load->model('extension/buylimit/module/buylimit');

		$problems = $this->model_extension_buylimit_module_buylimit->check($this->model_extension_buylimit_module_buylimit->getCartQuantities());

		if ($problems) {
			$lines = array_map(fn($problem) => htmlspecialchars($this->describe($problem), ENT_QUOTES, 'UTF-8'), $problems);

			$args['payment'] = '<div class="alert alert-warning" id="buylimit-warning"><i class="fa-solid fa-hand"></i> ' . implode('<br/>', $lines) . '</div>';
		}
	}

	/**
	 * Event: catalog/view/product/product/before. Shows the limit next to the stock status.
	 */
	public function product(string &$route, array &$args, mixed &$code): void {
		if (!$this->config->get('module_buylimit_status') || !$this->config->get('module_buylimit_notice') || empty($args['product_id'])) {
			return;
		}

		$this->load->model('extension/buylimit/module/buylimit');

		$rule = $this->model_extension_buylimit_module_buylimit->getRule((int)$args['product_id']);

		if ($rule) {
			$this->load->language('extension/buylimit/module/buylimit');

			$args['stock'] = ($args['stock'] ?? '') . ' · ' . htmlspecialchars(sprintf($this->language->get('text_notice'), (int)$rule['quantity'], (int)$rule['days']), ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Event: catalog/view/product/product/after. The product page script shows cart errors only in
	 * #error-<key> elements, so add one above the Add to Cart button.
	 */
	public function productHtml(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_buylimit_status') || empty($args['product_id'])) {
			return;
		}

		$this->load->model('extension/buylimit/module/buylimit');

		if ($this->model_extension_buylimit_module_buylimit->getRule((int)$args['product_id'])) {
			$output = preg_replace('/(<button[^>]*id="button-cart")/', '<div id="error-buylimit" class="invalid-feedback mb-2"></div>$1', $output, 1);
		}
	}

	/**
	 * The answer to a blocked cart or payment request.
	 */
	public function blocked(): void {
		$this->response->addHeader('Content-Type: application/json');
		// "warning" shows as an alert on most pages; the product page only fills #error-<key>, see productHtml().
		$this->response->setOutput(json_encode(['error' => ['warning' => self::$message, 'buylimit' => self::$message]]));
	}

	private function stop(string &$route, array $quantities): void {
		$problems = $this->model_extension_buylimit_module_buylimit->check($quantities);

		if ($problems) {
			self::$message = implode(' ', array_map(fn($problem) => $this->describe($problem), $problems));

			$route = 'extension/buylimit/module/buylimit.blocked';
		}
	}

	private function describe(array $problem): string {
		$this->load->language('extension/buylimit/module/buylimit');

		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct($problem['product_id']);

		$name = html_entity_decode((string)($product['name'] ?? ''), ENT_QUOTES, 'UTF-8');

		if ($problem['bought']) {
			return sprintf($this->language->get('error_bought'), $problem['limit'], $name, $problem['days'], $problem['bought'], $problem['left']);
		}

		return sprintf($this->language->get('error_limit'), $problem['limit'], $name, $problem['days']);
	}
}

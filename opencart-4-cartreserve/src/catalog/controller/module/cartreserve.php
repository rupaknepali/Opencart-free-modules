<?php
namespace Opencart\Catalog\Controller\Extension\Cartreserve\Module;
/**
 * Cart Stock Reservation: adding a low-stock product to the cart holds those units for a few minutes, so other
 * shoppers can only add what is left. The cart shows a countdown to the real end of the hold, and says so when
 * the hold has ended.
 */
class Cartreserve extends \Opencart\System\Engine\Controller {
	private static string $message = '';
	private static int $edited = 0;

	private function enabled(): bool {
		return (bool)$this->config->get('module_cartreserve_status');
	}

	private function minutes(): int {
		$minutes = (int)$this->config->get('module_cartreserve_minutes');

		return $minutes > 0 ? $minutes : 15;
	}

	/**
	 * Only products that subtract stock get holds, and with a threshold only while stock is at or below it.
	 */
	private function qualifies(array $stock): bool {
		$threshold = (int)$this->config->get('module_cartreserve_threshold');

		return $stock && $stock['subtract'] && ($threshold <= 0 || (int)$stock['quantity'] <= $threshold);
	}

	private function model(): object {
		$this->load->model('extension/cartreserve/module/cartreserve');

		return $this->model_extension_cartreserve_module_cartreserve;
	}

	/**
	 * What stops this shopper from having $quantity units, or [] if nothing does.
	 */
	private function problem(int $product_id, int $quantity, int $in_cart): array {
		$model = $this->model();

		$held = $model->getHeldByOthers($product_id, $this->session->getId());

		if (!$held) {
			return [];
		}

		$stock = $model->getStock($product_id);

		$available = max(0, (int)($stock['quantity'] ?? 0) - $held);

		if ($quantity <= $available) {
			return [];
		}

		return ['name' => html_entity_decode((string)($stock['name'] ?? ''), ENT_QUOTES, 'UTF-8'), 'stock' => (int)$stock['quantity'], 'held' => $held, 'available' => $available, 'more' => max(0, $available - $in_cart), 'in_cart' => $in_cart];
	}

	private function describe(array $problem): string {
		$this->load->language('extension/cartreserve/module/cartreserve');

		if (!empty($problem['checkout'])) {
			return sprintf($this->language->get('error_checkout'), $problem['name'], $problem['available'], $problem['in_cart'], $problem['held']);
		}

		if ($problem['more'] > 0) {
			return sprintf($this->language->get('error_more'), $problem['more'], $problem['name'], $problem['held'], $problem['stock']);
		}

		if ($problem['in_cart'] > 0 && $problem['available'] > 0) {
			return sprintf($this->language->get('error_max'), $problem['available'], $problem['name'], $problem['held']);
		}

		return sprintf($this->language->get('error_none'), $problem['stock'], $problem['name'], $this->minutes());
	}

	/**
	 * Event catalog/controller/checkout/cart.add/before
	 */
	public function add(string &$route, array &$args): void {
		if (!$this->enabled()) {
			return;
		}

		$product_id = (int)($this->request->post['product_id'] ?? 0);
		$quantity = max(1, (int)($this->request->post['quantity'] ?? 1));

		$cart = $this->model()->getCartQuantities();

		$problem = $this->problem($product_id, ($cart[$product_id] ?? 0) + $quantity, $cart[$product_id] ?? 0);

		if ($problem) {
			self::$message = $this->describe($problem);

			$route = 'extension/cartreserve/module/cartreserve.blocked';
		}
	}

	/**
	 * Event catalog/controller/checkout/cart.add/after: hold what is now in the cart.
	 */
	public function added(string &$route, array &$args, mixed &$output): void {
		if (!$this->enabled()) {
			return;
		}

		$this->hold((int)($this->request->post['product_id'] ?? 0));
	}

	/**
	 * Event catalog/controller/checkout/cart.edit/before: a bigger quantity is checked like an add.
	 */
	public function edit(string &$route, array &$args): void {
		if (!$this->enabled()) {
			return;
		}

		$key = (int)($this->request->post['key'] ?? 0);
		$quantity = (int)($this->request->post['quantity'] ?? 1);

		$cart = $this->model()->getCartQuantities();

		foreach ($this->cart->getProducts() as $product) {
			if ((int)$product['cart_id'] == $key) {
				$product_id = (int)$product['product_id'];

				if ($quantity > (int)$product['quantity']) {
					self::$edited = $product_id;

					$problem = $this->problem($product_id, $cart[$product_id] - (int)$product['quantity'] + $quantity, $cart[$product_id]);

					if ($problem) {
						self::$message = $this->describe($problem);

						$route = 'extension/cartreserve/module/cartreserve.blocked';
					}
				}

				break;
			}
		}
	}

	/**
	 * Events checkout/cart.edit/after, checkout/cart.remove/after and common/cart.remove/after:
	 * smaller or removed cart lines shrink or drop their hold; a bigger quantity gets a fresh hold.
	 */
	public function sync(string &$route, array &$args, mixed &$output): void {
		if (!$this->enabled()) {
			return;
		}

		$model = $this->model();

		$session_id = $this->session->getId();

		$cart = $model->getCartQuantities();

		foreach ($model->getHolds($session_id) as $product_id => $hold) {
			$quantity = $cart[$product_id] ?? 0;

			if (!$quantity) {
				$model->deleteHold($session_id, $product_id);
			} elseif ($quantity < (int)$hold['quantity']) {
				$model->reduceHold($session_id, $product_id, $quantity);
			}
		}

		if (self::$edited) {
			$this->hold(self::$edited);
		}
	}

	private function hold(int $product_id): void {
		$model = $this->model();

		$session_id = $this->session->getId();

		$quantity = $model->getCartQuantities()[$product_id] ?? 0;

		if (!$quantity || !$this->qualifies($model->getStock($product_id))) {
			return;
		}

		$hold = $model->getHolds($session_id)[$product_id] ?? [];

		// A failed add (for example a missing option) leaves the cart and the hold as they were.
		if (!$hold || (int)$hold['seconds'] <= 0 || $quantity > (int)$hold['quantity']) {
			$model->setHold($session_id, (int)$this->customer->getId(), $product_id, $quantity, $this->minutes());
		}

		if (mt_rand(1, 20) == 1) {
			$model->deleteOld();
		}
	}

	/**
	 * Event catalog/view/checkout/cart_list/after: the countdown above the cart table. The cart list is
	 * reloaded after every change, so the notice stays up to date.
	 */
	public function notice(string &$route, array &$args, mixed &$output): void {
		if (!$this->enabled() || !$this->config->get('module_cartreserve_show_cart')) {
			return;
		}

		$model = $this->model();

		$cart = $model->getCartQuantities();

		$holds = array_intersect_key($model->getHolds($this->session->getId()), $cart);

		if (!$holds) {
			return;
		}

		$this->load->language('extension/cartreserve/module/cartreserve');

		$active = [];
		$ended = [];

		foreach ($holds as $product_id => $hold) {
			$name = htmlspecialchars(html_entity_decode((string)($model->getStock($product_id)['name'] ?? ''), ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			if ((int)$hold['seconds'] > 0) {
				$active[] = ['text' => sprintf($this->language->get('text_held'), (int)$hold['quantity'], $name), 'seconds' => (int)$hold['seconds']];
			} else {
				$ended[] = sprintf($this->language->get('text_ended'), $name, date($this->language->get('time_hold'), strtotime($hold['date_expire'])));
			}
		}

		usort($active, fn(array $a, array $b): int => $a['seconds'] <=> $b['seconds']);

		$data['active'] = $active;
		$data['ended'] = $ended;
		$data['text_title'] = $this->language->get('text_title');
		$data['text_why'] = $this->language->get('text_why');
		$data['text_left'] = $this->language->get('text_left');
		$data['text_over'] = $this->language->get('text_over');

		$output = $this->load->view('extension/cartreserve/module/cartreserve', $data) . $output;
	}

	/**
	 * Event catalog/view/checkout/confirm/before: no payment button while other shoppers hold the units.
	 */
	public function confirm(string &$route, array &$args, mixed &$code): void {
		if (!$this->enabled()) {
			return;
		}

		$problems = $this->problems();

		if ($problems) {
			$args['payment'] = '<div class="alert alert-warning" id="cartreserve-warning"><i class="fa-solid fa-hourglass-half"></i> ' . implode('<br/>', array_map(fn($problem) => htmlspecialchars($this->describe($problem), ENT_QUOTES, 'UTF-8'), $problems)) . '</div>';
		}
	}

	/**
	 * Event: every payment extension controller (a wildcard "before" event). Only the ".confirm" call places the order.
	 */
	public function payment(string &$route, array &$args): void {
		if (!$this->enabled() || !str_ends_with($route, '.confirm')) {
			return;
		}

		$problems = $this->problems();

		if ($problems) {
			self::$message = implode(' ', array_map(fn($problem) => $this->describe($problem), $problems));

			$route = 'extension/cartreserve/module/cartreserve.blocked';
		}
	}

	private function problems(): array {
		$problems = [];

		foreach ($this->model()->getCartQuantities() as $product_id => $quantity) {
			$problem = $this->problem($product_id, $quantity, $quantity);

			if ($problem) {
				$problem['checkout'] = true;
				$problems[] = $problem;
			}
		}

		return $problems;
	}

	/**
	 * Event catalog/controller/checkout/success/before: the order took the stock, so the holds can go.
	 */
	public function release(string &$route, array &$args): void {
		if ($this->enabled()) {
			$this->model()->deleteHolds($this->session->getId());
		}
	}

	/**
	 * Event catalog/view/product/product/before: "· 2 in other shoppers' carts" next to the stock status.
	 */
	public function product(string &$route, array &$args, mixed &$code): void {
		if (!$this->enabled() || !$this->config->get('module_cartreserve_show_product') || empty($args['product_id'])) {
			return;
		}

		$held = $this->model()->getHeldByOthers((int)$args['product_id'], $this->session->getId());

		if ($held) {
			$this->load->language('extension/cartreserve/module/cartreserve');

			$args['stock'] = ($args['stock'] ?? '') . ' · ' . htmlspecialchars(sprintf($this->language->get('text_product'), $held), ENT_QUOTES, 'UTF-8');
		}
	}

	/**
	 * Event catalog/view/product/product/after. The product page script shows cart errors only in
	 * #error-<key> elements, so add one above the Add to Cart button.
	 */
	public function productHtml(string &$route, array &$args, mixed &$output): void {
		if ($this->enabled() && !empty($args['product_id'])) {
			$output = preg_replace('/(<button[^>]*id="button-cart")/', '<div id="error-cartreserve" class="invalid-feedback mb-2"></div>$1', $output, 1);
		}
	}

	/**
	 * The answer to a blocked cart or payment request.
	 */
	public function blocked(): void {
		$this->response->addHeader('Content-Type: application/json');
		// "warning" shows as an alert on most pages; the product page only fills #error-<key>, see productHtml().
		$this->response->setOutput(json_encode(['error' => ['warning' => self::$message, 'cartreserve' => self::$message]]));
	}
}

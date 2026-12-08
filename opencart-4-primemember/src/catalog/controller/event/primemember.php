<?php
namespace Opencart\Catalog\Controller\Extension\Primemember\Event;
use Opencart\System\Library\Extension\Primemember\Membership;
/**
 * Prime Membership storefront events: activation from orders, member-only shipping, payment methods
 * and coupons, the messaging-app choice at registration, and the Prime notes on the account,
 * product and cart pages.
 */
class Primemember extends \Opencart\System\Engine\Controller {
	private ?Membership $membership = null;

	/**
	 * Order status before the change, by order ID (the registry only holds objects, and each event
	 * call gets a new controller instance, so this is static).
	 */
	private static array $previous = [];

	private function membership(): Membership {
		return $this->membership ??= new Membership($this->registry);
	}

	private function customerId(): int {
		return (int)$this->customer->getId();
	}

	/**
	 * Startup action. Ends the logged-in customer's membership the moment it runs out, and runs the
	 * reminder/expiry job at most every 15 minutes, so benefits pause on time even without a cron job.
	 */
	public function index(): void {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		if ($this->customer->isLogged()) {
			$member = $membership->member($this->customerId());

			if ($member && $member['status'] == 'active' && strtotime($member['date_end']) <= time()) {
				$membership->end($this->customerId(), 'expired');

				// The customer object loaded the Prime group at startup: reload it on the next request.
				$this->customer->login($this->customer->getEmail(), '', true);
			}
		}

		if (!$this->cache->get('primemember_run')) {
			$this->cache->set('primemember_run', time(), 900);

			$membership->maintain(25);
		}
	}

	/**
	 * Trigger: catalog/model/checkout/order.addHistory/before
	 *
	 * Remembers the order's status before the change, to know if this is a new order.
	 */
	public function orderBefore(string &$route, array &$args): void {
		$order_id = (int)($args[0] ?? 0);

		$query = $this->db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'");

		self::$previous[$order_id] = (int)($query->row['order_status_id'] ?? 0);
	}

	/**
	 * Trigger: catalog/model/checkout/order.addHistory/after
	 *
	 * Admin status changes run through this model too (the admin order page calls the storefront API).
	 */
	public function orderAfter(string &$route, array &$args, &$output): void {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$order_id = (int)($args[0] ?? 0);
		$order_status_id = (int)($args[1] ?? 0);

		$activate = array_map('intval', (array)$membership->get('activate_status'));

		if (!$activate) {
			$activate = array_map('intval', (array)$this->config->get('config_complete_status'));
		}

		if (in_array($order_status_id, $activate)) {
			$membership->activateOrder($order_id);
		} elseif (in_array($order_status_id, array_map('intval', (array)$membership->get('revoke_status')))) {
			$membership->revokeOrder($order_id);
		}

		// Order status by WhatsApp / Viber: new orders, and changes the admin sends with "Notify" ticked.
		$previous = self::$previous[$order_id] ?? 0;

		if ($membership->get('order_message') && $order_status_id && (!empty($args[3]) || !$previous)) {
			$this->orderMessage($order_id, $order_status_id, (string)($args[2] ?? ''), !empty($args[3]));
		}
	}

	private function orderMessage(int $order_id, int $order_status_id, string $comment, bool $notify): void {
		$order = $this->db->query("SELECT `order_id`, `customer_id`, `firstname`, `lastname`, `email`, `telephone`, `language_id`, `store_name` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;

		if (!$order || !$order['customer_id']) {
			return;
		}

		$status = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . $order_status_id . "' AND `language_id` = '" . (int)$order['language_id'] . "'")->row['name'] ?? '';

		$comment = trim(html_entity_decode($comment, ENT_QUOTES, 'UTF-8'));

		$text = strtr($this->membership()->text('order_template'), [
			'{firstname}' => html_entity_decode($order['firstname'], ENT_QUOTES, 'UTF-8'),
			'{order_id}'  => $order_id,
			'{status}'    => html_entity_decode($status, ENT_QUOTES, 'UTF-8'),
			'{comment}'   => $notify && $comment !== '' ? "\n" . $comment : '',
			'{store}'     => html_entity_decode($order['store_name'], ENT_QUOTES, 'UTF-8'),
			'{link}'      => $this->url->link('account/order.info', 'language=' . $this->config->get('config_language') . '&order_id=' . $order_id)
		]);

		$customer = ['customer_id' => (int)$order['customer_id'], 'telephone' => $order['telephone']];

		$result = $this->membership()->message($customer, $text);

		if ($result) {
			$this->membership()->history((int)$order['customer_id'], 'order_message', $order_id, 0, null, null, $result);
		}
	}

	/**
	 * Trigger: catalog/model/checkout/payment_method.getMethods/after
	 */
	public function payment(string &$route, array &$args, &$output): void {
		$membership = $this->membership();
		$mode = (string)$membership->get('payment_mode');
		$codes = (array)$membership->get('payment_codes');

		if (!$membership->enabled() || !$mode || !$codes || !is_array($output)) {
			return;
		}

		$active = $membership->isActive($this->customerId());

		if ($mode == 'only' && $active) {
			$only = array_intersect_key($output, array_flip($codes));

			// Never leave a member with no way to pay.
			if ($only) {
				$output = $only;
			}
		} elseif ($mode == 'additional' && !$active) {
			foreach ($codes as $code) {
				unset($output[$code]);
			}
		}
	}

	/**
	 * Trigger: catalog/model/checkout/shipping_method.getMethods/after
	 */
	public function shipping(string &$route, array &$args, &$output): void {
		if (is_array($output) && isset($output['primemember']) && $this->config->get('shipping_primemember_exclusive')) {
			$output = ['primemember' => $output['primemember']];
		}
	}

	/**
	 * Trigger: catalog/model/marketing/coupon.getCoupon/after
	 *
	 * Member-only coupons are invalid for everyone else.
	 */
	public function coupon(string &$route, array &$args, &$output): void {
		if (!empty($output['coupon_id']) && in_array((int)$output['coupon_id'], $this->membership()->couponIds()) && !$this->membership()->isActive($this->customerId())) {
			$output = [];
		}
	}

	/**
	 * Trigger: catalog/model/account/customer.addCustomer/after
	 */
	public function register(string &$route, array &$args, &$output): void {
		$channel = (string)($this->request->post['primemember_channel'] ?? '');

		if ($output && $channel && in_array($channel, (array)$this->membership()->get('channels'))) {
			$this->membership()->saveContact((int)$output, $channel, (string)($this->request->post['primemember_phone'] ?? ''));
		}
	}

	/**
	 * Trigger: catalog/view/account/register/after
	 *
	 * Adds "Send my notifications by WhatsApp / Viber" and a link to the Prime benefits.
	 */
	public function registerForm(string &$route, array &$args, string &$output): void {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$this->load->language('extension/primemember/account/prime', 'prime');

		$data['channels'] = array_values(array_intersect(['whatsapp', 'viber'], (array)$membership->get('channels')));
		$data['href'] = $this->url->link('extension/primemember/account/prime', 'language=' . $this->config->get('config_language'));
		$data['contact'] = ['channel' => '', 'phone' => ''];
		$data['form'] = false;

		foreach ($this->language->all() as $key => $value) {
			if (str_starts_with($key, 'prime_')) {
				$data[substr($key, 6)] = $value;
			}
		}

		$html = $this->load->view('extension/primemember/account/prime_contact', $data);

		$start = strpos($output, 'id="account"');
		$end = $start !== false ? strpos($output, '</fieldset>', $start) : false;

		if ($end !== false) {
			$output = substr_replace($output, $html, $end, 0);
		}
	}

	/**
	 * Trigger: catalog/view/account/account/after
	 */
	public function account(string &$route, array &$args, string &$output): void {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$this->load->language('extension/primemember/account/prime', 'prime');

		$href = $this->url->link('extension/primemember/account/prime', 'language=' . $this->config->get('config_language'));
		$member = $membership->member($this->customerId());

		if ($membership->isActive($this->customerId())) {
			$days = max(0, (int)ceil((strtotime($member['date_end']) - time()) / 86400));
			$text = sprintf($this->language->get('prime_text_account_active'), date($this->language->get('date_format_short'), strtotime($member['date_end'])), $days);
			$button = $this->language->get('prime_button_manage');
		} elseif ($member) {
			$text = $this->language->get('prime_text_account_expired');
			$button = $this->language->get('prime_button_renew');
		} else {
			$text = $this->language->get('prime_text_account_upgrade');
			$button = $this->language->get('prime_button_upgrade');
		}

		$html = '<div class="alert alert-warning d-flex flex-wrap align-items-center gap-2 primemember-account"><i class="fa-solid fa-crown"></i> <span class="me-auto">' . $text . '</span><a href="' . $href . '" class="btn btn-warning btn-sm">' . $button . '</a></div>';

		$position = strpos($output, '<h1');

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	/**
	 * Trigger: catalog/view/product/product/after
	 *
	 * "Prime members pay $X" under the price.
	 */
	public function product(string &$route, array &$args, string &$output): void {
		$membership = $this->membership();

		if (!$membership->enabled() || !$membership->get('product_badge') || empty($args['price']) || empty($args['product_id'])) {
			return;
		}

		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct((int)$args['product_id']);

		if (!$product) {
			return;
		}

		$price = (float)$product['special'] ? (float)$product['special'] : (float)$product['price'];
		$discount = $membership->discounts([['product_id' => (int)$args['product_id'], 'total' => $price, 'quantity' => 1]])[0] ?? 0;

		if ($discount <= 0) {
			return;
		}

		$this->load->language('extension/primemember/account/prime', 'prime');

		$amount = $this->currency->format($this->tax->calculate($price - $discount, $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		if ($membership->isActive($this->customerId())) {
			$html = '<div class="primemember-price alert alert-warning py-2"><i class="fa-solid fa-crown"></i> ' . sprintf($this->language->get('prime_text_price_member'), $amount) . '</div>';
		} else {
			$href = $this->url->link('extension/primemember/account/prime', 'language=' . $this->config->get('config_language'));
			$html = '<div class="primemember-price alert alert-light border py-2"><i class="fa-solid fa-crown text-warning"></i> ' . sprintf($this->language->get('prime_text_price_guest'), $amount, $href) . '</div>';
		}

		$start = strpos($output, 'price-new');
		$end = $start !== false ? strpos($output, '</ul>', $start) : false;

		if ($end !== false) {
			$output = substr_replace($output, $html, $end + 5, 0);
		}
	}

	/**
	 * Trigger: catalog/view/checkout/cart/after
	 *
	 * Tells non-members how much Prime would save on this cart.
	 */
	public function cart(string &$route, array &$args, string &$output): void {
		$membership = $this->membership();

		if (!$membership->enabled() || !$membership->get('cart_teaser')) {
			return;
		}

		$this->load->language('extension/primemember/account/prime', 'prime');

		$href = $this->url->link('extension/primemember/account/prime', 'language=' . $this->config->get('config_language'));
		$products = $this->cart->getProducts();
		$has_plan = (bool)array_intersect(array_column($products, 'product_id'), array_keys($membership->planProducts()));

		if ($has_plan && !$this->customer->isLogged()) {
			$html = '<div class="alert alert-info"><i class="fa-solid fa-circle-info"></i> ' . sprintf($this->language->get('prime_text_login_needed'), $this->url->link('account/login', 'language=' . $this->config->get('config_language')), $this->url->link('account/register', 'language=' . $this->config->get('config_language'))) . '</div>';
		} elseif (!$has_plan && !$membership->isActive($this->customerId())) {
			$saving = array_sum($membership->discounts($products));

			if ($saving <= 0) {
				return;
			}

			$html = '<div class="alert alert-light border"><i class="fa-solid fa-crown text-warning"></i> ' . sprintf($this->language->get('prime_text_cart_teaser'), $this->currency->format($saving, $this->session->data['currency']), $href) . '</div>';
		} else {
			return;
		}

		$position = strpos($output, '<div id="shopping-cart"');

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	/**
	 * Trigger: catalog/controller/checkout/checkout/before
	 *
	 * A membership belongs to an account, so a plan can't be bought with guest checkout.
	 */
	public function checkout(string &$route, array &$args): void {
		if ($this->customer->isLogged() || !$this->membership()->enabled()) {
			return;
		}

		if (array_intersect(array_column($this->cart->getProducts(), 'product_id'), array_keys($this->membership()->planProducts()))) {
			$this->session->data['redirect'] = $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language')));
		}
	}
}

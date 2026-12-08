<?php
require_once(DIR_SYSTEM . 'library/primemember/membership.php');
/**
 * Prime Membership storefront events for OpenCart 3.0.x: activation from orders, member-only
 * shipping, payment methods and coupons, the messaging-app choice at registration, the Prime notes
 * on the account, product and cart pages, and the reminder/expiry job (header event + cron URL).
 */
class ControllerExtensionEventPrimemember extends Controller {
	/**
	 * Order status before the change, by order ID (each event call gets a new controller instance).
	 */
	private static $previous = array();

	/**
	 * Prime shipping quote for this request, so exclusive mode asks for it only once.
	 */
	private static $prime_quote = null;

	/**
	 * Whether a member-only payment method is offered in this request ("only" mode).
	 */
	private static $listed_payment = null;

	private $membership = null;

	private function membership() {
		if ($this->membership === null) {
			$this->membership = new \Primemember\Membership($this->registry);
		}

		return $this->membership;
	}

	private function customerId() {
		return (int)$this->customer->getId();
	}

	/**
	 * Trigger: catalog/controller/common/header/before
	 *
	 * OpenCart 3 has no startup actions or cron table, so the header event ends the logged-in
	 * customer's membership the moment it runs out, and runs the reminder/expiry job at most every
	 * 15 minutes. Add the cron URL from the module settings to a real cron job for exact timing.
	 */
	public function header(&$route, &$data) {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		if ($this->customer->isLogged()) {
			$member = $membership->member($this->customerId());

			if ($member && $member['status'] == 'active' && strtotime($member['date_end']) <= time()) {
				$membership->end($this->customerId(), 'expired');

				// The customer object loaded the Prime group already: reload it on the next request.
				$this->customer->login($this->customer->getEmail(), '', true);
			}
		}

		// The OpenCart 3 file cache keeps entries for an hour, so the 15 minutes are checked here.
		$last = (int)$this->cache->get('primemember_run');

		if ($last < time() - 900) {
			$this->cache->set('primemember_run', time());

			$membership->maintain(25);
		}
	}

	/**
	 * Cron URL: index.php?route=extension/event/primemember/cron&key=...
	 */
	public function cron() {
		$membership = $this->membership();

		$key = isset($this->request->get['key']) ? (string)$this->request->get['key'] : '';

		if ($key === '' || !hash_equals($membership->cronKey(), $key)) {
			$this->response->addHeader($this->request->server['SERVER_PROTOCOL'] . ' 403 Forbidden');
			$this->response->setOutput('Forbidden');

			return;
		}

		$result = $membership->maintain(500);

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($result));
	}

	/**
	 * Trigger: catalog/model/checkout/order/addOrderHistory/before
	 *
	 * Remembers the order's status before the change, to know if this is a new order.
	 */
	public function orderBefore(&$route, &$args) {
		$order_id = isset($args[0]) ? (int)$args[0] : 0;

		$query = $this->db->query("SELECT `order_status_id` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'");

		self::$previous[$order_id] = isset($query->row['order_status_id']) ? (int)$query->row['order_status_id'] : 0;
	}

	/**
	 * Trigger: catalog/model/checkout/order/addOrderHistory/after
	 *
	 * Admin status changes run through this model too (the admin order page calls the storefront API).
	 */
	public function orderAfter(&$route, &$args, &$output) {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$order_id = isset($args[0]) ? (int)$args[0] : 0;
		$order_status_id = isset($args[1]) ? (int)$args[1] : 0;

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
		$previous = isset(self::$previous[$order_id]) ? self::$previous[$order_id] : 0;

		if ($membership->get('order_message') && $order_status_id && (!empty($args[3]) || !$previous)) {
			$this->orderMessage($order_id, $order_status_id, isset($args[2]) ? (string)$args[2] : '', !empty($args[3]));
		}
	}

	private function orderMessage($order_id, $order_status_id, $comment, $notify) {
		$order = $this->db->query("SELECT `order_id`, `customer_id`, `firstname`, `lastname`, `email`, `telephone`, `language_id`, `store_name` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . (int)$order_id . "'")->row;

		if (!$order || !$order['customer_id']) {
			return;
		}

		$status = $this->db->query("SELECT `name` FROM `" . DB_PREFIX . "order_status` WHERE `order_status_id` = '" . (int)$order_status_id . "' AND `language_id` = '" . (int)$order['language_id'] . "'")->row;

		$comment = trim(html_entity_decode($comment, ENT_QUOTES, 'UTF-8'));

		$text = strtr($this->membership()->text('order_template'), array(
			'{firstname}' => html_entity_decode($order['firstname'], ENT_QUOTES, 'UTF-8'),
			'{order_id}'  => $order_id,
			'{status}'    => html_entity_decode(isset($status['name']) ? $status['name'] : '', ENT_QUOTES, 'UTF-8'),
			'{comment}'   => $notify && $comment !== '' ? "\n" . $comment : '',
			'{store}'     => html_entity_decode($order['store_name'], ENT_QUOTES, 'UTF-8'),
			'{link}'      => $this->url->link('account/order/info', 'order_id=' . (int)$order_id, true)
		));

		$customer = array('customer_id' => (int)$order['customer_id'], 'telephone' => $order['telephone']);

		$result = $this->membership()->message($customer, $text);

		if ($result) {
			$this->membership()->history((int)$order['customer_id'], 'order_message', $order_id, 0, null, null, $result);
		}
	}

	/**
	 * Trigger: catalog/model/extension/payment/(any)/getMethod/after
	 *
	 * OpenCart 3 asks each payment extension separately, so this runs once per method.
	 */
	public function payment(&$route, &$args, &$output) {
		$membership = $this->membership();
		$mode = (string)$membership->get('payment_mode');
		$codes = (array)$membership->get('payment_codes');

		if (!$output || !$mode || !$codes || !$membership->enabled()) {
			return;
		}

		// extension/payment/<code>/getMethod
		$parts = explode('/', $route);
		$code = isset($parts[2]) ? $parts[2] : '';

		$active = $membership->isActive($this->customerId());

		if ($mode == 'only' && $active && !in_array($code, $codes)) {
			// Never leave a member with no way to pay: hide this method only if a listed one is offered.
			if ($this->listedPaymentOffered($codes, $args)) {
				$output = array();
			}
		} elseif ($mode == 'additional' && !$active && in_array($code, $codes)) {
			$output = array();
		}
	}

	/**
	 * True if at least one of the member payment methods is offered for this address and total
	 * (other extensions may hide it too). Asked once per request.
	 */
	private function listedPaymentOffered($codes, $args) {
		if (self::$listed_payment === null) {
			self::$listed_payment = false;

			$installed = array_column($this->db->query("SELECT `code` FROM `" . DB_PREFIX . "extension` WHERE `type` = 'payment'")->rows, 'code');

			foreach ($codes as $listed) {
				if (!in_array($listed, $installed) || !$this->config->get('payment_' . $listed . '_status') || !is_file(DIR_APPLICATION . 'model/extension/payment/' . basename($listed) . '.php')) {
					continue;
				}

				$this->load->model('extension/payment/' . basename($listed));

				$method = $this->{'model_extension_payment_' . basename($listed)}->getMethod(isset($args[0]) ? $args[0] : array(), isset($args[1]) ? $args[1] : 0);

				if ($method) {
					self::$listed_payment = true;

					break;
				}
			}
		}

		return self::$listed_payment;
	}

	/**
	 * Trigger: catalog/model/extension/shipping/(any)/getQuote/after
	 *
	 * Exclusive mode: when the Prime member rate applies, the other shipping methods are hidden.
	 */
	public function shipping(&$route, &$args, &$output) {
		if (!$output || strpos($route, 'extension/shipping/primemember/') === 0 || !$this->config->get('shipping_primemember_status') || !$this->config->get('shipping_primemember_exclusive')) {
			return;
		}

		if (self::$prime_quote === null) {
			$this->load->model('extension/shipping/primemember');

			self::$prime_quote = (bool)$this->model_extension_shipping_primemember->getQuote(isset($args[0]) ? $args[0] : array());
		}

		if (self::$prime_quote) {
			$output = array();
		}
	}

	/**
	 * Trigger: catalog/model/extension/total/coupon/getCoupon/after
	 *
	 * Member-only coupons are invalid for everyone else.
	 */
	public function coupon(&$route, &$args, &$output) {
		if (!empty($output['coupon_id']) && in_array((int)$output['coupon_id'], $this->membership()->couponIds()) && !$this->membership()->isActive($this->customerId())) {
			$output = array();
		}
	}

	/**
	 * Trigger: catalog/model/account/customer/addCustomer/after
	 */
	public function register(&$route, &$args, &$output) {
		$channel = isset($this->request->post['primemember_channel']) ? (string)$this->request->post['primemember_channel'] : '';
		$phone = isset($this->request->post['primemember_phone']) ? (string)$this->request->post['primemember_phone'] : '';

		if ($output && $channel && in_array($channel, (array)$this->membership()->get('channels'))) {
			$this->membership()->saveContact((int)$output, $channel, $phone);
		}
	}

	/**
	 * Trigger: catalog/view/account/register/after
	 *
	 * Adds "Also send to WhatsApp / Viber" and a link to the Prime benefits.
	 */
	public function registerForm(&$route, &$data, &$output) {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$view = $this->language->load('extension/account/prime');

		$view['channels'] = array_values(array_intersect(array('whatsapp', 'viber'), (array)$membership->get('channels')));
		$view['href'] = $this->url->link('extension/account/prime', '', true);
		$view['contact'] = array('channel' => '', 'phone' => '');
		$view['form'] = false;

		$html = $this->load->view('extension/account/prime_contact', $view);

		$start = strpos($output, 'id="account"');
		$end = $start !== false ? strpos($output, '</fieldset>', $start) : false;

		if ($end !== false) {
			$output = substr_replace($output, $html, $end, 0);
		}
	}

	/**
	 * Trigger: catalog/view/account/account/after
	 */
	public function account(&$route, &$data, &$output) {
		$membership = $this->membership();

		if (!$membership->enabled()) {
			return;
		}

		$this->load->language('extension/account/prime');

		$href = $this->url->link('extension/account/prime', '', true);
		$member = $membership->member($this->customerId());

		if ($membership->isActive($this->customerId())) {
			$days = max(0, (int)ceil((strtotime($member['date_end']) - time()) / 86400));
			$text = sprintf($this->language->get('text_account_active'), date($this->language->get('date_format_short'), strtotime($member['date_end'])), $days);
			$button = $this->language->get('button_manage');
		} elseif ($member) {
			$text = $this->language->get('text_account_expired');
			$button = $this->language->get('button_renew');
		} else {
			$text = $this->language->get('text_account_upgrade');
			$button = $this->language->get('button_upgrade');
		}

		$html = '<div class="alert alert-warning clearfix primemember-account"><a href="' . $href . '" class="btn btn-warning btn-sm pull-right">' . $button . '</a><i class="fa fa-star"></i> ' . $text . '</div>';

		$start = strpos($output, 'id="content"');
		$position = $start !== false ? strpos($output, '<h2', $start) : false;

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	/**
	 * Trigger: catalog/view/product/product/after
	 *
	 * "Prime members pay $X" under the price.
	 */
	public function product(&$route, &$data, &$output) {
		$membership = $this->membership();

		if (!$membership->enabled() || !$membership->get('product_badge') || empty($data['price']) || empty($data['product_id'])) {
			return;
		}

		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct((int)$data['product_id']);

		if (!$product) {
			return;
		}

		$price = (float)$product['special'] ? (float)$product['special'] : (float)$product['price'];
		$discounts = $membership->discounts(array(array('product_id' => (int)$data['product_id'], 'total' => $price, 'quantity' => 1)));
		$discount = isset($discounts[0]) ? $discounts[0] : 0;

		if ($discount <= 0) {
			return;
		}

		$this->load->language('extension/account/prime');

		$amount = $this->currency->format($this->tax->calculate($price - $discount, $product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		if ($membership->isActive($this->customerId())) {
			$html = '<div class="alert alert-warning primemember-price"><i class="fa fa-star"></i> ' . sprintf($this->language->get('text_price_member'), $amount) . '</div>';
		} else {
			$href = $this->url->link('extension/account/prime', '', true);
			$html = '<div class="well well-sm primemember-price"><i class="fa fa-star text-warning"></i> ' . sprintf($this->language->get('text_price_guest'), $amount, $href) . '</div>';
		}

		$position = strpos($output, '<div id="product"');

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	/**
	 * Trigger: catalog/view/checkout/cart/after
	 *
	 * Tells non-members how much Prime would save on this cart.
	 */
	public function cart(&$route, &$data, &$output) {
		$membership = $this->membership();

		if (!$membership->enabled() || !$membership->get('cart_teaser')) {
			return;
		}

		$this->load->language('extension/account/prime');

		$href = $this->url->link('extension/account/prime', '', true);
		$products = $this->cart->getProducts();
		$has_plan = (bool)array_intersect(array_column($products, 'product_id'), array_keys($membership->planProducts()));

		if ($has_plan && !$this->customer->isLogged()) {
			$html = '<div class="alert alert-info"><i class="fa fa-info-circle"></i> ' . sprintf($this->language->get('text_login_needed'), $this->url->link('account/login', '', true), $this->url->link('account/register', '', true)) . '</div>';
		} elseif (!$has_plan && !$membership->isActive($this->customerId())) {
			$saving = array_sum($membership->discounts($products));

			if ($saving <= 0) {
				return;
			}

			$html = '<div class="well well-sm"><i class="fa fa-star text-warning"></i> ' . sprintf($this->language->get('text_cart_teaser'), $this->currency->format($saving, $this->session->data['currency']), $href) . '</div>';
		} else {
			return;
		}

		$start = strpos($output, 'id="content"');
		$position = $start !== false ? strpos($output, '<h1', $start) : false;

		if ($position !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	/**
	 * Trigger: catalog/controller/checkout/checkout/before
	 *
	 * A membership belongs to an account, so a plan can't be bought with guest checkout.
	 */
	public function checkout(&$route, &$data) {
		if ($this->customer->isLogged() || !$this->membership()->enabled()) {
			return;
		}

		if (array_intersect(array_column($this->cart->getProducts(), 'product_id'), array_keys($this->membership()->planProducts()))) {
			$this->session->data['redirect'] = $this->url->link('checkout/checkout', '', true);

			$this->response->redirect($this->url->link('account/login', '', true));
		}
	}
}

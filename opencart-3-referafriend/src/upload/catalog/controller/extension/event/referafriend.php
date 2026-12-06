<?php
/**
 * Refer a Friend for OpenCart 3.0.x: referral links, a welcome coupon for the friend and a reward for the
 * referrer after the friend's first order.
 */
class ControllerExtensionEventReferafriend extends Controller {
	private $cookie = 'referafriend';

	/**
	 * Trigger: catalog/view/common/header/after
	 *
	 * Remembers the referral code from a link like https://store.com/?ref=AB12CD34 and shows the
	 * invitation (after clicking a link) or the welcome coupon (after signing up) once.
	 */
	public function header(&$route, &$args, &$output) {
		if (!$this->config->get('module_referafriend_status')) {
			return;
		}

		$this->capture();

		$this->load->language('extension/module/referafriend', 'referafriend');

		$language = $this->language->get('referafriend');

		$data = array();

		if (!empty($this->session->data['referafriend_welcome'])) {
			$data['message'] = sprintf($language->get('text_welcome'), $this->discountText(), $this->session->data['referafriend_welcome']);

			unset($this->session->data['referafriend_welcome']);
		} elseif (!empty($this->session->data['referafriend_invite']) && !$this->customer->isLogged()) {
			$data['message'] = sprintf($language->get('text_invite'), $this->session->data['referafriend_invite'], $this->url->link('account/register', '', true), $this->discountText());

			unset($this->session->data['referafriend_invite']);
		}

		if (!$data) {
			return;
		}

		$html = $this->load->view('extension/module/referafriend_notice', $data);

		if (preg_match('/<body[^>]*>/i', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $match[0][1] + strlen($match[0][0]), 0);
		}
	}

	private function capture() {
		$param = $this->config->get('module_referafriend_param') ? $this->config->get('module_referafriend_param') : 'ref';

		if (empty($this->request->get[$param]) || !is_string($this->request->get[$param])) {
			return;
		}

		$code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $this->request->get[$param]));

		$referrer = $this->db->query("SELECT c.`customer_id`, c.`firstname` FROM `" . DB_PREFIX . "referafriend_code` rc LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = rc.`customer_id`) WHERE rc.`code` = '" . $this->db->escape($code) . "' AND c.`status` = '1'")->row;

		// Unknown codes and people clicking their own link are ignored.
		if (!$referrer || ($this->customer->isLogged() && $this->customer->getId() == $referrer['customer_id'])) {
			return;
		}

		$days = max(1, (int)$this->config->get('module_referafriend_days'));

		setcookie($this->cookie, $code, array(
			'expires'  => time() + $days * 86400,
			'path'     => '/',
			'secure'   => !empty($this->request->server['HTTPS']),
			'httponly' => true,
			'samesite' => 'Lax'
		));

		$this->request->cookie[$this->cookie] = $code;

		if (!$this->customer->isLogged()) {
			$this->session->data['referafriend_invite'] = $referrer['firstname'];
		}
	}

	/**
	 * Trigger: catalog/model/account/customer/addCustomer/after
	 *
	 * A new account created with a referral cookie gets its welcome coupon, already applied to the cart.
	 */
	public function register(&$route, &$args, &$output) {
		$code = isset($this->request->cookie[$this->cookie]) ? (string)$this->request->cookie[$this->cookie] : '';

		if (!$this->config->get('module_referafriend_status') || !$code || !$output) {
			return;
		}

		$friend_id = (int)$output;

		$referrer = $this->db->query("SELECT c.`customer_id`, c.`email` FROM `" . DB_PREFIX . "referafriend_code` rc LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = rc.`customer_id`) WHERE rc.`code` = '" . $this->db->escape($code) . "' AND c.`status` = '1'")->row;

		$email = isset($args[0]['email']) ? (string)$args[0]['email'] : '';

		if (!$referrer || $referrer['customer_id'] == $friend_id || utf8_strtolower($referrer['email']) == utf8_strtolower($email)) {
			return;
		}

		$coupon = $this->addCoupon($friend_id);

		$this->db->query("INSERT INTO `" . DB_PREFIX . "referafriend` SET `referrer_id` = '" . (int)$referrer['customer_id'] . "', `friend_id` = '" . $friend_id . "', `coupon_id` = '" . (int)$coupon['coupon_id'] . "', `coupon` = '" . $this->db->escape($coupon['code']) . "', `ip` = '" . $this->db->escape(isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '') . "', `status` = 'pending', `date_added` = NOW()");

		// Apply it to the cart right away and tell the friend once.
		$this->session->data['coupon'] = $coupon['code'];
		$this->session->data['referafriend_welcome'] = $coupon['code'];

		unset($this->session->data['referafriend_invite']);

		setcookie($this->cookie, '', array('expires' => time() - 3600, 'path' => '/'));
	}

	/**
	 * Trigger: catalog/model/checkout/order/addOrderHistory/after
	 *
	 * When the friend's first order reaches a reward status, the referrer gets store credit or reward points.
	 * Order status changes made in the admin also run through this model (via the API).
	 */
	public function reward(&$route, &$args, &$output) {
		if (!$this->config->get('module_referafriend_status')) {
			return;
		}

		$order_id = isset($args[0]) ? (int)$args[0] : 0;
		$order_status_id = isset($args[1]) ? (int)$args[1] : 0;

		$statuses = $this->config->get('module_referafriend_reward_status');

		if (!is_array($statuses) || !$statuses) {
			$statuses = (array)$this->config->get('config_complete_status');
		}

		if (!in_array($order_status_id, array_map('intval', $statuses))) {
			return;
		}

		$order = $this->db->query("SELECT `customer_id`, `firstname`, `total` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;

		if (!$order || !$order['customer_id'] || (float)$order['total'] < (float)$this->config->get('module_referafriend_reward_min')) {
			return;
		}

		$referral = $this->db->query("SELECT * FROM `" . DB_PREFIX . "referafriend` WHERE `friend_id` = '" . (int)$order['customer_id'] . "' AND `status` = 'pending'")->row;

		if (!$referral) {
			return;
		}

		// Claim the referral first, so two status changes at once can't pay twice.
		$this->db->query("UPDATE `" . DB_PREFIX . "referafriend` SET `status` = 'rewarded', `order_id` = '" . $order_id . "', `date_rewarded` = NOW() WHERE `referral_id` = '" . (int)$referral['referral_id'] . "' AND `status` = 'pending'");

		if (!$this->db->countAffected()) {
			return;
		}

		$this->load->language('extension/module/referafriend', 'referafriend');

		$description = sprintf($this->language->get('referafriend')->get('text_reward_description'), $order['firstname'], $order_id);
		$amount = (float)$this->config->get('module_referafriend_reward');

		if ($this->config->get('module_referafriend_reward_type') == 'points') {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_reward` SET `customer_id` = '" . (int)$referral['referrer_id'] . "', `order_id` = '" . $order_id . "', `description` = '" . $this->db->escape($description) . "', `points` = '" . (int)$amount . "', `date_added` = NOW()");
		} else {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_transaction` SET `customer_id` = '" . (int)$referral['referrer_id'] . "', `order_id` = '" . $order_id . "', `description` = '" . $this->db->escape($description) . "', `amount` = '" . $amount . "', `date_added` = NOW()");
		}
	}

	/**
	 * Trigger: catalog/view/account/account/after
	 *
	 * Adds a "Refer a friend" link to the My Account page, after the My Orders list.
	 */
	public function account(&$route, &$args, &$output) {
		if (!$this->config->get('module_referafriend_status')) {
			return;
		}

		$this->load->language('extension/module/referafriend', 'referafriend');

		$language = $this->language->get('referafriend');

		$html = '<h2>' . $language->get('heading_title') . '</h2><ul class="list-unstyled"><li><a href="' . $this->url->link('extension/module/referafriend', '', true) . '">' . $language->get('text_account_link') . '</a></li></ul>';

		// The second list inside #content is "My Orders".
		$start = strpos($output, 'id="content"');
		$first = $start !== false ? strpos($output, '</ul>', $start) : false;
		$second = $first !== false ? strpos($output, '</ul>', $first + 5) : false;

		if ($second !== false) {
			$output = substr_replace($output, $html, $second + 5, 0);
		}
	}

	private function addCoupon($friend_id) {
		do {
			$code = 'RF' . strtoupper(substr(bin2hex(random_bytes(5)), 0, 8));
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		$type = $this->config->get('module_referafriend_discount_type') == 'F' ? 'F' : 'P';
		$valid = max(1, (int)$this->config->get('module_referafriend_valid'));

		// One use, logged-in customers only.
		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET `name` = '" . $this->db->escape('Refer a Friend: customer #' . $friend_id) . "', `code` = '" . $this->db->escape($code) . "', `type` = '" . $type . "', `discount` = '" . (float)$this->config->get('module_referafriend_discount') . "', `logged` = '1', `shipping` = '0', `total` = '" . (float)$this->config->get('module_referafriend_min_total') . "', `date_start` = CURDATE(), `date_end` = DATE_ADD(CURDATE(), INTERVAL " . $valid . " DAY), `uses_total` = '1', `uses_customer` = '1', `status` = '1', `date_added` = NOW()");

		return array('coupon_id' => $this->db->getLastId(), 'code' => $code);
	}

	private function discountText() {
		$discount = (float)$this->config->get('module_referafriend_discount');

		if ($this->config->get('module_referafriend_discount_type') == 'F') {
			return $this->currency->format($discount, $this->session->data['currency']);
		}

		return rtrim(rtrim(number_format($discount, 2, '.', ''), '0'), '.') . '%';
	}
}

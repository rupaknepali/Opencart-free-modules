<?php
/**
 * Refer a Friend for OpenCart 3.0.x: settings and the list of referrals.
 */
class ControllerExtensionModuleReferafriend extends Controller {
	private $error = array();

	private $defaults = array(
		'module_referafriend_status'        => 0,
		'module_referafriend_param'         => 'ref',
		'module_referafriend_days'          => 30,
		'module_referafriend_discount_type' => 'P',
		'module_referafriend_discount'      => 10,
		'module_referafriend_min_total'     => 0,
		'module_referafriend_valid'         => 30,
		'module_referafriend_reward_type'   => 'credit',
		'module_referafriend_reward'        => 10,
		'module_referafriend_reward_min'    => 0,
		'module_referafriend_reward_status' => array()
	);

	public function index() {
		$this->load->language('extension/module/referafriend');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$this->model_setting_setting->editSetting('module_referafriend', array(
				'module_referafriend_status'        => (int)!empty($post['module_referafriend_status']),
				'module_referafriend_param'         => $post['module_referafriend_param'],
				'module_referafriend_days'          => max(1, (int)(isset($post['module_referafriend_days']) ? $post['module_referafriend_days'] : 30)),
				'module_referafriend_discount_type' => (isset($post['module_referafriend_discount_type']) && $post['module_referafriend_discount_type'] == 'F') ? 'F' : 'P',
				'module_referafriend_discount'      => (float)$post['module_referafriend_discount'],
				'module_referafriend_min_total'     => max(0, (float)(isset($post['module_referafriend_min_total']) ? $post['module_referafriend_min_total'] : 0)),
				'module_referafriend_valid'         => max(1, (int)(isset($post['module_referafriend_valid']) ? $post['module_referafriend_valid'] : 30)),
				'module_referafriend_reward_type'   => (isset($post['module_referafriend_reward_type']) && $post['module_referafriend_reward_type'] == 'points') ? 'points' : 'credit',
				'module_referafriend_reward'        => (float)$post['module_referafriend_reward'],
				'module_referafriend_reward_min'    => max(0, (float)(isset($post['module_referafriend_reward_min']) ? $post['module_referafriend_reward_min'] : 0)),
				'module_referafriend_reward_status' => array_values(array_map('intval', isset($post['module_referafriend_reward_status']) ? (array)$post['module_referafriend_reward_status'] : array()))
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/referafriend', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/referafriend', $token, true))
		);

		$data['action'] = $this->url->link('extension/module/referafriend', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		foreach (array('warning', 'param', 'discount', 'reward') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_referafriend');

		foreach ($this->defaults as $key => $value) {
			if ($this->request->server['REQUEST_METHOD'] == 'POST') {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : (is_array($value) ? array() : '');
			} else {
				$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
			}
		}

		if (!$data['module_referafriend_reward_status']) {
			$data['module_referafriend_reward_status'] = (array)$this->config->get('config_complete_status');
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['currency'] = $this->config->get('config_currency');

		// Referrals
		$data['referrals'] = array();

		$query = $this->db->query("SELECT r.*, CONCAT(c1.`firstname`, ' ', c1.`lastname`) AS referrer, CONCAT(c2.`firstname`, ' ', c2.`lastname`) AS friend FROM `" . DB_PREFIX . "referafriend` r LEFT JOIN `" . DB_PREFIX . "customer` c1 ON (c1.`customer_id` = r.`referrer_id`) LEFT JOIN `" . DB_PREFIX . "customer` c2 ON (c2.`customer_id` = r.`friend_id`) ORDER BY r.`date_added` DESC LIMIT 100");

		foreach ($query->rows as $row) {
			$data['referrals'][] = array(
				'referrer'      => $row['referrer'],
				'referrer_href' => $this->url->link('customer/customer/edit', $token . '&customer_id=' . $row['referrer_id'], true),
				'friend'        => $row['friend'],
				'friend_href'   => $this->url->link('customer/customer/edit', $token . '&customer_id=' . $row['friend_id'], true),
				'coupon'        => $row['coupon'],
				'ip'            => $row['ip'],
				'status'        => $this->language->get('text_status_' . $row['status']),
				'order_id'      => $row['order_id'],
				'order_href'    => $row['order_id'] ? $this->url->link('sale/order/info', $token . '&order_id=' . $row['order_id'], true) : '',
				'date_added'    => date($this->language->get('date_format_short'), strtotime($row['date_added']))
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/referafriend', $data));
	}

	protected function validate() {
		$post = $this->request->post;

		if (!$this->user->hasPermission('modify', 'extension/module/referafriend')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		if (!preg_match('/^[a-z0-9_]{1,20}$/', isset($post['module_referafriend_param']) ? (string)$post['module_referafriend_param'] : '')) {
			$this->error['param'] = $this->language->get('error_param');
		}

		$discount = isset($post['module_referafriend_discount']) ? (float)$post['module_referafriend_discount'] : 0;

		if ($discount <= 0) {
			$this->error['discount'] = $this->language->get('error_discount');
		} elseif ((!isset($post['module_referafriend_discount_type']) || $post['module_referafriend_discount_type'] != 'F') && $discount > 100) {
			$this->error['discount'] = $this->language->get('error_percent');
		}

		if (!isset($post['module_referafriend_reward']) || (float)$post['module_referafriend_reward'] <= 0) {
			$this->error['reward'] = $this->language->get('error_reward');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "referafriend_code` (
			`customer_id` INT(11) NOT NULL,
			`code` VARCHAR(16) NOT NULL,
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`customer_id`),
			UNIQUE KEY `code` (`code`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "referafriend` (
			`referral_id` INT(11) NOT NULL AUTO_INCREMENT,
			`referrer_id` INT(11) NOT NULL,
			`friend_id` INT(11) NOT NULL,
			`coupon_id` INT(11) NOT NULL DEFAULT '0',
			`coupon` VARCHAR(20) NOT NULL DEFAULT '',
			`ip` VARCHAR(40) NOT NULL DEFAULT '',
			`order_id` INT(11) NOT NULL DEFAULT '0',
			`status` VARCHAR(16) NOT NULL DEFAULT 'pending',
			`date_added` DATETIME NOT NULL,
			`date_rewarded` DATETIME DEFAULT NULL,
			PRIMARY KEY (`referral_id`),
			UNIQUE KEY `friend_id` (`friend_id`),
			KEY `referrer_id` (`referrer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->load->model('setting/event');

		$events = array(
			'catalog/view/common/header/after'                    => 'header',
			'catalog/model/account/customer/addCustomer/after'    => 'register',
			'catalog/model/checkout/order/addOrderHistory/after'  => 'reward',
			'catalog/view/account/account/after'                  => 'account'
		);

		foreach ($events as $trigger => $method) {
			$this->model_setting_event->addEvent('referafriend', $trigger, 'extension/event/referafriend/' . $method);
		}
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('referafriend');

		// Coupons and rewards already given stay in OpenCart; only the referral records are removed.
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "referafriend`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "referafriend_code`");
	}
}

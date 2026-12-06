<?php
namespace Opencart\Admin\Controller\Extension\Referafriend\Module;
/**
 * Refer a Friend: settings and the list of referrals.
 */
class Referafriend extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/referafriend/module/referafriend';

	private array $defaults = [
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
		'module_referafriend_reward_status' => []
	];

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('module_referafriend');

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		if (!$data['module_referafriend_reward_status']) {
			$data['module_referafriend_reward_status'] = (array)$this->config->get('config_complete_status');
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['currency'] = $this->config->get('config_currency');

		// Referrals
		$data['referrals'] = [];

		$query = $this->db->query("SELECT r.*, CONCAT(c1.`firstname`, ' ', c1.`lastname`) AS referrer, CONCAT(c2.`firstname`, ' ', c2.`lastname`) AS friend FROM `" . DB_PREFIX . "referafriend` r LEFT JOIN `" . DB_PREFIX . "customer` c1 ON (c1.`customer_id` = r.`referrer_id`) LEFT JOIN `" . DB_PREFIX . "customer` c2 ON (c2.`customer_id` = r.`friend_id`) ORDER BY r.`date_added` DESC LIMIT 100");

		foreach ($query->rows as $row) {
			$data['referrals'][] = [
				'referrer'      => $row['referrer'],
				'referrer_href' => $this->url->link('customer/customer.form', $token . '&customer_id=' . $row['referrer_id']),
				'friend'        => $row['friend'],
				'friend_href'   => $this->url->link('customer/customer.form', $token . '&customer_id=' . $row['friend_id']),
				'coupon'        => $row['coupon'],
				'ip'            => $row['ip'],
				'status'        => $this->language->get('text_status_' . $row['status']),
				'order_id'      => $row['order_id'],
				'order_href'    => $row['order_id'] ? $this->url->link('sale/order.info', $token . '&order_id=' . $row['order_id']) : '',
				'date_added'    => date($this->language->get('date_format_short'), strtotime($row['date_added']))
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		if (!preg_match('/^[a-z0-9_]{1,20}$/', (string)($post['module_referafriend_param'] ?? ''))) {
			$json['error']['param'] = $this->language->get('error_param');
		}

		if ((float)($post['module_referafriend_discount'] ?? 0) <= 0) {
			$json['error']['discount'] = $this->language->get('error_discount');
		}

		if (($post['module_referafriend_discount_type'] ?? 'P') == 'P' && (float)($post['module_referafriend_discount'] ?? 0) > 100) {
			$json['error']['discount'] = $this->language->get('error_percent');
		}

		if ((float)($post['module_referafriend_reward'] ?? 0) <= 0) {
			$json['error']['reward'] = $this->language->get('error_reward');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_referafriend', [
				'module_referafriend_status'        => (int)!empty($post['module_referafriend_status']),
				'module_referafriend_param'         => $post['module_referafriend_param'],
				'module_referafriend_days'          => max(1, (int)($post['module_referafriend_days'] ?? 30)),
				'module_referafriend_discount_type' => ($post['module_referafriend_discount_type'] ?? 'P') == 'F' ? 'F' : 'P',
				'module_referafriend_discount'      => (float)$post['module_referafriend_discount'],
				'module_referafriend_min_total'     => max(0, (float)($post['module_referafriend_min_total'] ?? 0)),
				'module_referafriend_valid'         => max(1, (int)($post['module_referafriend_valid'] ?? 30)),
				'module_referafriend_reward_type'   => ($post['module_referafriend_reward_type'] ?? '') == 'points' ? 'points' : 'credit',
				'module_referafriend_reward'        => (float)$post['module_referafriend_reward'],
				'module_referafriend_reward_min'    => max(0, (float)($post['module_referafriend_reward_min'] ?? 0)),
				'module_referafriend_reward_status' => array_values(array_map('intval', (array)($post['module_referafriend_reward_status'] ?? [])))
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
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

		$this->load->model('setting/startup');

		$this->model_setting_startup->addStartup([
			'code'        => 'referafriend',
			'description' => 'Refer a Friend: remember referral links',
			'action'      => 'catalog/extension/referafriend/event/referafriend',
			'status'      => 1,
			'sort_order'  => 0
		]);

		$this->load->model('setting/event');

		$events = [
			'catalog/model/account/customer.addCustomer/after' => 'register',
			'catalog/model/checkout/order.addHistory/after'    => 'reward',
			'catalog/view/common/header/after'                 => 'notice',
			'catalog/view/account/account/after'               => 'account'
		];

		foreach ($events as $trigger => $method) {
			$this->model_setting_event->addEvent([
				'code'        => 'referafriend',
				'description' => 'Refer a Friend',
				'trigger'     => $trigger,
				'action'      => 'extension/referafriend/event/referafriend.' . $method,
				'status'      => 1,
				'sort_order'  => 0
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('referafriend');

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('referafriend');

		// Coupons and rewards already given stay in OpenCart; only the referral records are removed.
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "referafriend`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "referafriend_code`");
	}
}

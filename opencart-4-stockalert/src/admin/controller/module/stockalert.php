<?php
namespace Opencart\Admin\Controller\Extension\Stockalert\Module;
/**
 * Low Stock Alerts: settings, the daily report URL and the current low-stock list.
 */
class Stockalert extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/stockalert/module/stockalert';

	private array $defaults = [
		'module_stockalert_status'    => 0,
		'module_stockalert_threshold' => 5,
		'module_stockalert_options'   => 1,
		'module_stockalert_instant'   => 1,
		'module_stockalert_digest'    => 1,
		'module_stockalert_email'     => ''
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

		$setting = $this->model_setting_setting->getSetting('module_stockalert');

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		$data['config_email'] = $this->config->get('config_email');
		$data['mail_off'] = !$this->config->get('config_mail_engine');
		$data['setting_mail'] = $this->url->link('setting/setting', $token);

		// The secret is created on install and kept on every save.
		$data['cron_url'] = !empty($setting['module_stockalert_key']) ? HTTP_CATALOG . 'index.php?route=extension/stockalert/module/stockalert.digest&key=' . $setting['module_stockalert_key'] : '';

		// Items at or below the saved threshold right now
		$this->load->model('extension/stockalert/module/stockalert');

		$alerted = $this->model_extension_stockalert_module_stockalert->getAlerted();

		$data['items'] = [];

		foreach ($this->model_extension_stockalert_module_stockalert->getLowStock((int)$data['module_stockalert_threshold'], [], (bool)$data['module_stockalert_options']) as $key => $item) {
			$data['items'][] = $item + [
				'href'    => $this->url->link('catalog/product.form', $token . '&product_id=' . $item['product_id']),
				'alerted' => isset($alerted[$key]) ? date($this->language->get('datetime_format'), strtotime($alerted[$key])) : ''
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

		$threshold = $post['module_stockalert_threshold'] ?? '';

		if (!is_numeric($threshold) || (int)$threshold < 0 || (int)$threshold != $threshold) {
			$json['error']['threshold'] = $this->language->get('error_threshold');
		}

		$emails = array_filter(array_map('trim', explode(',', html_entity_decode((string)($post['module_stockalert_email'] ?? ''), ENT_QUOTES, 'UTF-8'))));

		foreach ($emails as $email) {
			if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$json['error']['email'] = sprintf($this->language->get('error_email'), $email);

				break;
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			// editSetting() replaces every key of the code: keep the report URL's secret.
			$key = $this->model_setting_setting->getValue('module_stockalert_key');

			$this->model_setting_setting->editSetting('module_stockalert', [
				'module_stockalert_status'    => (int)!empty($post['module_stockalert_status']),
				'module_stockalert_threshold' => (int)$threshold,
				'module_stockalert_options'   => (int)!empty($post['module_stockalert_options']),
				'module_stockalert_instant'   => (int)!empty($post['module_stockalert_instant']),
				'module_stockalert_digest'    => (int)!empty($post['module_stockalert_digest']),
				'module_stockalert_email'     => implode(', ', $emails),
				'module_stockalert_key'       => $key ? $key : bin2hex(random_bytes(16))
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "stockalert` (
			`product_id` INT(11) NOT NULL,
			`product_option_value_id` INT(11) NOT NULL DEFAULT '0',
			`quantity` INT(11) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`product_id`, `product_option_value_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_stockalert', [
			'module_stockalert_key' => bin2hex(random_bytes(16))
		]);

		$this->load->model('setting/event');

		$this->model_setting_event->addEvent([
			'code'        => 'stockalert',
			'description' => 'Low Stock Alerts: check stock after an order status change',
			'trigger'     => 'catalog/model/checkout/order.addHistory/after',
			'action'      => 'extension/stockalert/module/stockalert.order',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('stockalert');

		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "stockalert`");
	}
}

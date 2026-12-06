<?php
/**
 * Low Stock Alerts for OpenCart 3.0.x: settings, the daily report URL and the current low-stock list.
 */
class ControllerExtensionModuleStockalert extends Controller {
	private $error = array();

	private $defaults = array(
		'module_stockalert_status'    => 0,
		'module_stockalert_threshold' => 5,
		'module_stockalert_options'   => 1,
		'module_stockalert_instant'   => 1,
		'module_stockalert_digest'    => 1,
		'module_stockalert_email'     => ''
	);

	public function index() {
		$this->load->language('extension/module/stockalert');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			// editSetting() replaces every key of the code: keep the report URL's secret.
			$key = $this->model_setting_setting->getSettingValue('module_stockalert_key');

			$this->model_setting_setting->editSetting('module_stockalert', array(
				'module_stockalert_status'    => (int)!empty($post['module_stockalert_status']),
				'module_stockalert_threshold' => (int)$post['module_stockalert_threshold'],
				'module_stockalert_options'   => (int)!empty($post['module_stockalert_options']),
				'module_stockalert_instant'   => (int)!empty($post['module_stockalert_instant']),
				'module_stockalert_digest'    => (int)!empty($post['module_stockalert_digest']),
				'module_stockalert_email'     => implode(', ', $this->emails()),
				'module_stockalert_key'       => $key ? $key : bin2hex(random_bytes(16))
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/stockalert', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/stockalert', $token, true))
		);

		$data['action'] = $this->url->link('extension/module/stockalert', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		foreach (array('warning', 'threshold', 'email') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		// Read the saved rows directly, so a fresh install shows the defaults.
		$setting = $this->model_setting_setting->getSetting('module_stockalert');

		foreach ($this->defaults as $key => $value) {
			if ($this->request->server['REQUEST_METHOD'] == 'POST') {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			} else {
				$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
			}
		}

		$data['config_email'] = $this->config->get('config_email');
		$data['mail_off'] = !$this->config->get('config_mail_engine');
		$data['setting_mail'] = $this->url->link('setting/setting', $token, true);

		// The secret is created on install and kept on every save.
		$data['cron_url'] = !empty($setting['module_stockalert_key']) ? HTTP_CATALOG . 'index.php?route=extension/module/stockalert/digest&key=' . $setting['module_stockalert_key'] : '';

		// Items at or below the saved threshold right now
		$this->load->model('extension/module/stockalert');

		$threshold = array_key_exists('module_stockalert_threshold', $setting) ? (int)$setting['module_stockalert_threshold'] : 5;
		$options = array_key_exists('module_stockalert_options', $setting) ? (bool)$setting['module_stockalert_options'] : true;

		$data['threshold'] = $threshold;

		$alerted = $this->model_extension_module_stockalert->getAlerted();

		$data['items'] = array();

		foreach ($this->model_extension_module_stockalert->getLowStock($threshold, array(), $options) as $key => $item) {
			$data['items'][] = $item + array(
				'href'    => $this->url->link('catalog/product/edit', $token . '&product_id=' . $item['product_id'], true),
				'alerted' => isset($alerted[$key]) ? date($this->language->get('datetime_format'), strtotime($alerted[$key])) : ''
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/stockalert', $data));
	}

	private function emails() {
		$value = isset($this->request->post['module_stockalert_email']) ? (string)$this->request->post['module_stockalert_email'] : '';

		return array_filter(array_map('trim', explode(',', html_entity_decode($value, ENT_QUOTES, 'UTF-8'))));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/stockalert')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$threshold = isset($this->request->post['module_stockalert_threshold']) ? $this->request->post['module_stockalert_threshold'] : '';

		if (!is_numeric($threshold) || (int)$threshold < 0 || (int)$threshold != $threshold) {
			$this->error['threshold'] = $this->language->get('error_threshold');
		}

		foreach ($this->emails() as $email) {
			if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
				$this->error['email'] = sprintf($this->language->get('error_email'), htmlspecialchars($email, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "stockalert` (
			`product_id` INT(11) NOT NULL,
			`product_option_value_id` INT(11) NOT NULL DEFAULT '0',
			`quantity` INT(11) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`product_id`, `product_option_value_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_stockalert', array('module_stockalert_key' => bin2hex(random_bytes(16))));

		$this->load->model('setting/event');

		$this->model_setting_event->addEvent('stockalert', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/stockalert/order');
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('stockalert');

		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "stockalert`");
	}
}

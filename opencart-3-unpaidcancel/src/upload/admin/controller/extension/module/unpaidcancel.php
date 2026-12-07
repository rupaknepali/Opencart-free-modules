<?php
/**
 * Auto-Cancel Unpaid Orders for OpenCart 3: remind customers who chose bank transfer, cheque and similar
 * methods, then cancel the order if it is still unpaid after a number of days.
 */
class ControllerExtensionModuleUnpaidcancel extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_unpaidcancel_status'        => 0,
			'module_unpaidcancel_methods'       => array('bank_transfer', 'cheque'),
			'module_unpaidcancel_statuses'      => array((int)$this->config->get('config_order_status_id')),
			'module_unpaidcancel_remind'        => 2,
			'module_unpaidcancel_cancel'        => 5,
			'module_unpaidcancel_cancel_status' => 7,
			'module_unpaidcancel_notify'        => 1,
			'module_unpaidcancel_auto'          => 1,
			'module_unpaidcancel_remind_text'   => '',
			'module_unpaidcancel_cancel_text'   => '',
			'module_unpaidcancel_key'           => ''
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_unpaidcancel');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/unpaidcancel');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$setting = $this->setting();

			$this->model_setting_setting->editSetting('module_unpaidcancel', array(
				'module_unpaidcancel_status'        => (int)!empty($post['module_unpaidcancel_status']),
				'module_unpaidcancel_methods'       => array_values(array_map('strval', (array)$post['module_unpaidcancel_methods'])),
				'module_unpaidcancel_statuses'      => array_values(array_map('intval', (array)$post['module_unpaidcancel_statuses'])),
				'module_unpaidcancel_remind'        => (int)$post['module_unpaidcancel_remind'],
				'module_unpaidcancel_cancel'        => (int)$post['module_unpaidcancel_cancel'],
				'module_unpaidcancel_cancel_status' => (int)$post['module_unpaidcancel_cancel_status'],
				'module_unpaidcancel_notify'        => (int)!empty($post['module_unpaidcancel_notify']),
				'module_unpaidcancel_auto'          => (int)!empty($post['module_unpaidcancel_auto']),
				'module_unpaidcancel_remind_text'   => utf8_substr(trim((string)$post['module_unpaidcancel_remind_text']), 0, 1000),
				'module_unpaidcancel_cancel_text'   => utf8_substr(trim((string)$post['module_unpaidcancel_cancel_text']), 0, 1000),
				'module_unpaidcancel_key'           => $setting['module_unpaidcancel_key'] ? $setting['module_unpaidcancel_key'] : token(32),
				'module_unpaidcancel_last'          => (int)$this->config->get('module_unpaidcancel_last')
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/unpaidcancel', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/unpaidcancel', $token, true))
		);

		foreach (array('warning', 'methods', 'statuses', 'remind', 'cancel', 'cancel_status') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/unpaidcancel', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$setting = $this->setting();

		$data += $setting;

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults()) as $key) {
				if ($key != 'module_unpaidcancel_key') {
					$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : array();
				}
			}
		}

		// Installed payment methods, with their names. A separate Language object keeps this page's own texts.
		$this->load->model('setting/extension');

		$data['payment_methods'] = array();

		foreach ($this->model_setting_extension->getInstalled('payment') as $code) {
			$language = new Language($this->config->get('config_admin_language'));
			$language->load('extension/payment/' . $code);

			$data['payment_methods'][] = array('code' => $code, 'name' => $language->get('heading_title'));
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['placeholder_remind'] = $this->language->get('text_remind_default');
		$data['placeholder_cancel'] = $this->language->get('text_cancel_default');

		$data['cron'] = HTTP_CATALOG . 'index.php?route=extension/module/unpaidcancel/run&key=' . $setting['module_unpaidcancel_key'];
		$data['text_last'] = sprintf($this->language->get('text_last'), (int)$this->config->get('module_unpaidcancel_last') ? date($this->language->get('datetime_format'), (int)$this->config->get('module_unpaidcancel_last')) : $this->language->get('text_never'));

		// What the next run would do.
		$this->load->model('extension/module/unpaidcancel');

		$data['due'] = array();

		foreach ($this->model_extension_module_unpaidcancel->getDue($setting, 100) as $order) {
			$data['due'][] = array(
				'order_id' => $order['order_id'],
				'customer' => $order['firstname'] . ' ' . $order['lastname'],
				'total'    => $this->currency->format((float)$order['total'], $order['currency_code'], (float)$order['currency_value']),
				'payment'  => $order['payment_code'],
				'age'      => sprintf($this->language->get('text_age'), floor($order['hours'] / 24), $order['hours'] % 24),
				'action'   => $order['action'],
				'text'     => $this->language->get('text_action_' . $order['action']),
				'href'     => $this->url->link('sale/order/info', $token . '&order_id=' . $order['order_id'], true)
			);
		}

		$data['logs'] = array();

		foreach ($this->model_extension_module_unpaidcancel->getLog() as $log) {
			$data['logs'][] = array(
				'order_id' => $log['order_id'],
				'customer' => trim($log['firstname'] . ' ' . $log['lastname']),
				'action'   => $this->language->get('text_action_' . $log['action']),
				'date'     => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'href'     => $this->url->link('sale/order/info', $token . '&order_id=' . $log['order_id'], true)
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/unpaidcancel', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/unpaidcancel')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$remind = isset($post['module_unpaidcancel_remind']) ? (int)$post['module_unpaidcancel_remind'] : 0;
		$cancel = isset($post['module_unpaidcancel_cancel']) ? (int)$post['module_unpaidcancel_cancel'] : 0;

		if ($cancel < 1 || $cancel > 365) {
			$this->error['cancel'] = $this->language->get('error_cancel');
		} elseif ($remind < 0 || ($remind && $remind >= $cancel)) {
			$this->error['remind'] = $this->language->get('error_remind');
		}

		if (empty($post['module_unpaidcancel_methods'])) {
			$this->error['methods'] = $this->language->get('error_methods');
		}

		if (empty($post['module_unpaidcancel_statuses'])) {
			$this->error['statuses'] = $this->language->get('error_statuses');
		} elseif (in_array((int)(isset($post['module_unpaidcancel_cancel_status']) ? $post['module_unpaidcancel_cancel_status'] : 0), array_map('intval', (array)$post['module_unpaidcancel_statuses']))) {
			$this->error['cancel_status'] = $this->language->get('error_cancel_status');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('extension/module/unpaidcancel');

		$this->model_extension_module_unpaidcancel->install();

		// The secret key for the cron URL.
		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_unpaidcancel', array('module_unpaidcancel_key' => token(32)));

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('unpaidcancel_auto');
		$this->model_setting_event->addEvent('unpaidcancel_auto', 'catalog/controller/common/footer/before', 'extension/module/unpaidcancel/auto');
	}

	public function uninstall(): void {
		$this->load->model('extension/module/unpaidcancel');

		$this->model_extension_module_unpaidcancel->uninstall();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('unpaidcancel_auto');
	}
}

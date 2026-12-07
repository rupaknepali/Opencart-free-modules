<?php
/**
 * Quick Order Form for OpenCart 3: a store front page where customers type or paste product codes and
 * quantities and add them all to the cart at once.
 */
class ControllerExtensionModuleQuickorder extends Controller {
	private $error = array();

	const FIELDS = array('MODEL', 'SKU', 'EAN', 'UPC', 'MPN');

	private $defaults = array(
		'module_quickorder_status'  => 0,
		'module_quickorder_login'   => 0,
		'module_quickorder_groups'  => array(),
		'module_quickorder_fields'  => array('MODEL', 'SKU'),
		'module_quickorder_rows'    => 5,
		'module_quickorder_account' => 1
	);

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_quickorder');

		$data = array();

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/quickorder');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$this->model_setting_setting->editSetting('module_quickorder', array(
				'module_quickorder_status'  => (int)!empty($post['module_quickorder_status']),
				'module_quickorder_login'   => (int)!empty($post['module_quickorder_login']),
				'module_quickorder_groups'  => array_values(array_map('intval', isset($post['module_quickorder_groups']) ? (array)$post['module_quickorder_groups'] : array())),
				'module_quickorder_fields'  => array_values(array_intersect(self::FIELDS, (array)$post['module_quickorder_fields'])),
				'module_quickorder_rows'    => (int)$post['module_quickorder_rows'],
				'module_quickorder_account' => (int)!empty($post['module_quickorder_account'])
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/quickorder', $token, true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_fields'] = isset($this->error['fields']) ? $this->error['fields'] : '';
		$data['error_rows'] = isset($this->error['rows']) ? $this->error['rows'] : '';

		$data['action'] = $this->url->link('extension/module/quickorder', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults) as $key) {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : (is_array($this->defaults[$key]) ? array() : 0);
			}
		}

		$data['fields'] = self::FIELDS;

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		// The page address, to put in a menu or an information page.
		$data['page_url'] = HTTP_CATALOG . 'index.php?route=extension/module/quickorder';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/quickorder', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/quickorder')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$fields = isset($this->request->post['module_quickorder_fields']) ? array_intersect(self::FIELDS, (array)$this->request->post['module_quickorder_fields']) : array();

		if (!$fields) {
			$this->error['fields'] = $this->language->get('error_fields');
		}

		$rows = isset($this->request->post['module_quickorder_rows']) ? (int)$this->request->post['module_quickorder_rows'] : 0;

		if ($rows < 1 || $rows > 50) {
			$this->error['rows'] = $this->language->get('error_rows');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('quickorder_account');
		$this->model_setting_event->addEvent('quickorder_account', 'catalog/view/account/account/after', 'extension/module/quickorder/account');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('quickorder_account');
	}
}

<?php
/**
 * Purchase Limit per Customer for OpenCart 3: settings and the per-product rules.
 */
class ControllerExtensionModuleBuylimit extends Controller {
	private $error = array();

	// Canceled, Denied, Failed, Refunded, Reversed, Chargeback, Expired and Voided in a standard install.
	private const IGNORE = array(7, 8, 10, 11, 12, 13, 14, 16);

	private function defaults(): array {
		return array(
			'module_buylimit_status' => 0,
			'module_buylimit_notice' => 1,
			'module_buylimit_ignore' => self::IGNORE
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_buylimit');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/buylimit');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_buylimit', array(
				'module_buylimit_status' => (int)!empty($post['module_buylimit_status']),
				'module_buylimit_notice' => (int)!empty($post['module_buylimit_notice']),
				'module_buylimit_ignore' => array_values(array_filter(array_map('intval', isset($post['module_buylimit_ignore']) ? (array)$post['module_buylimit_ignore'] : array())))
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/buylimit', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/buylimit', $token, true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/buylimit', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['add_rule'] = html_entity_decode($this->url->link('extension/module/buylimit/addRule', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_rule'] = html_entity_decode($this->url->link('extension/module/buylimit/deleteRule', $token, true), ENT_QUOTES, 'UTF-8');
		$data['rule_list'] = html_entity_decode($this->url->link('extension/module/buylimit/rules', $token, true), ENT_QUOTES, 'UTF-8');
		$data['autocomplete'] = html_entity_decode($this->url->link('catalog/product/autocomplete', $token, true), ENT_QUOTES, 'UTF-8');

		$data += $this->setting();

		$data['module_buylimit_ignore'] = array_map('intval', (array)$data['module_buylimit_ignore']);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['rules'] = $this->getRules();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/buylimit', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/buylimit')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	private function getRules(): string {
		$this->load->language('extension/module/buylimit');

		$this->load->model('extension/module/buylimit');

		$model = $this->model_extension_module_buylimit;

		$ignore = (array)$this->setting()['module_buylimit_ignore'];

		$data['rules'] = array();

		foreach ($model->getRules() as $rule) {
			$ordered = $model->getOrdered((int)$rule['product_id'], (int)$rule['days'], $ignore);

			$data['rules'][] = array(
				'rule_id' => $rule['rule_id'],
				'name'    => $rule['name'],
				'href'    => $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $rule['product_id'], true),
				'limit'   => sprintf($this->language->get('text_rule'), $rule['quantity'], $rule['days']),
				'ordered' => sprintf($this->language->get('text_ordered'), $ordered['units'], $ordered['customers'])
			);
		}

		$data['text_no_rules'] = $this->language->get('text_no_rules');
		$data['button_remove'] = $this->language->get('button_remove');

		return $this->load->view('extension/module/buylimit_rules', $data);
	}

	public function rules(): void {
		$this->response->setOutput($this->getRules());
	}

	public function addRule(): void {
		$this->load->language('extension/module/buylimit');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/buylimit')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$product_id = isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0;
		$quantity = isset($this->request->post['quantity']) ? (int)$this->request->post['quantity'] : 0;
		$days = isset($this->request->post['days']) ? (int)$this->request->post['days'] : 0;

		$this->load->model('catalog/product');

		if (!$product_id || !$this->model_catalog_product->getProduct($product_id)) {
			$json['error']['product'] = $this->language->get('error_product');
		}

		if ($quantity < 1 || $quantity > 100000) {
			$json['error']['quantity'] = $this->language->get('error_quantity');
		}

		if ($days < 1 || $days > 3650) {
			$json['error']['days'] = $this->language->get('error_days');
		}

		if (!$json) {
			$this->load->model('extension/module/buylimit');

			$this->model_extension_module_buylimit->addRule($product_id, $quantity, $days);

			$json['success'] = $this->language->get('text_rule_added');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRule(): void {
		$this->load->language('extension/module/buylimit');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/buylimit')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/module/buylimit');

			$this->model_extension_module_buylimit->deleteRule(isset($this->request->get['rule_id']) ? (int)$this->request->get['rule_id'] : 0);

			$json['success'] = $this->language->get('text_rule_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/module/buylimit');

		$this->model_extension_module_buylimit->install();

		$this->load->model('setting/event');

		$events = array(
			'buylimit_add'          => array('catalog/controller/checkout/cart/add/before', 'add'),
			'buylimit_edit'         => array('catalog/controller/checkout/cart/edit/before', 'edit'),
			'buylimit_confirm'      => array('catalog/view/checkout/confirm/before', 'confirm'),
			'buylimit_payment'      => array('catalog/controller/extension/payment/*/before', 'payment'),
			'buylimit_product'      => array('catalog/view/product/product/before', 'product'),
			'buylimit_product_html' => array('catalog/view/product/product/after', 'productHtml')
		);

		foreach ($events as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], 'extension/module/buylimit/' . $event[1]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/module/buylimit');

		$this->model_extension_module_buylimit->uninstall();

		$this->load->model('setting/event');

		foreach (array('buylimit_add', 'buylimit_edit', 'buylimit_confirm', 'buylimit_payment', 'buylimit_product', 'buylimit_product_html') as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

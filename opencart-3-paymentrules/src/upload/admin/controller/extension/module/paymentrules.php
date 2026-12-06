<?php
/**
 * Payment Method Rules for OpenCart 3.0.x: show a payment method only for chosen customer groups,
 * order totals, shipping methods and products.
 */
class ControllerExtensionModulePaymentrules extends Controller {
	private $error = array();
	private $rules = array();

	public function index() {
		$this->load->language('extension/module/paymentrules');

		$this->document->setTitle($this->language->get('heading_title'));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_paymentrules', array(
				'module_paymentrules_status' => (int)!empty($this->request->post['module_paymentrules_status']),
				'module_paymentrules_rule'   => $this->rules
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/paymentrules', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/paymentrules', $token, true))
		);

		$data['action'] = $this->url->link('extension/module/paymentrules', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_rule'] = isset($this->error['rule']) ? $this->error['rule'] : array();

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$data['module_paymentrules_status'] = !empty($this->request->post['module_paymentrules_status']);
			$rules = isset($this->request->post['rule']) ? (array)$this->request->post['rule'] : array();
		} else {
			$data['module_paymentrules_status'] = (int)$this->config->get('module_paymentrules_status');
			$rules = $this->config->get('module_paymentrules_rule');
		}

		$data['rules'] = array();

		foreach (is_array($rules) ? $rules : array() as $key => $rule) {
			$data['rules'][$key] = $rule + array('payment' => '', 'customer_group' => array(), 'total_min' => '', 'total_max' => '', 'shipping' => array(), 'category' => array(), 'note' => '');
		}

		// New rules added in the browser get numbers after the existing ones.
		$data['next_row'] = $data['rules'] ? max(array_map('intval', array_keys($data['rules']))) + 1 : 0;

		$this->load->model('setting/extension');

		// Installed payment and shipping methods, with their names
		$data['payments'] = $this->extensions('payment');
		$data['shippings'] = $this->extensions('shipping');

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('catalog/category');

		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/paymentrules', $data));
	}

	private function extensions($type) {
		$extensions = array();

		foreach ($this->model_setting_extension->getInstalled($type) as $code) {
			if (!is_file(DIR_APPLICATION . 'controller/extension/' . $type . '/' . $code . '.php')) {
				continue;
			}

			// Load into its own key, so our own language strings are not overwritten.
			$this->load->language('extension/' . $type . '/' . $code, 'extension');

			$extensions[] = array(
				'code' => $code,
				'name' => strip_tags($this->language->get('extension')->get('heading_title'))
			);
		}

		return $extensions;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/paymentrules')) {
			$this->error['warning'] = $this->language->get('error_permission');

			return false;
		}

		$this->rules = array();

		foreach (isset($this->request->post['rule']) ? (array)$this->request->post['rule'] : array() as $key => $rule) {
			$payment = preg_replace('/[^a-z0-9_]/', '', isset($rule['payment']) ? (string)$rule['payment'] : '');

			if (!$payment) {
				$this->error['rule'][$key] = $this->language->get('error_payment');

				continue;
			}

			$min = isset($rule['total_min']) ? trim((string)$rule['total_min']) : '';
			$max = isset($rule['total_max']) ? trim((string)$rule['total_max']) : '';

			if (($min !== '' && !is_numeric($min)) || ($max !== '' && !is_numeric($max)) || ($min !== '' && $max !== '' && (float)$max < (float)$min)) {
				$this->error['rule'][$key] = $this->language->get('error_total');

				continue;
			}

			$shipping = array();

			foreach (isset($rule['shipping']) ? (array)$rule['shipping'] : array() as $code) {
				$shipping[] = preg_replace('/[^a-z0-9_]/', '', (string)$code);
			}

			$this->rules[] = array(
				'payment'        => $payment,
				'customer_group' => array_values(array_map('intval', isset($rule['customer_group']) ? (array)$rule['customer_group'] : array())),
				'total_min'      => $min === '' ? '' : (float)$min,
				'total_max'      => $max === '' ? '' : (float)$max,
				'shipping'       => $shipping,
				'category'       => array_values(array_map('intval', isset($rule['category']) ? (array)$rule['category'] : array())),
				'note'           => isset($rule['note']) ? trim((string)$rule['note']) : ''
			);
		}

		if (!empty($this->error['rule'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install() {
		$this->load->model('setting/event');

		// Fires after every payment extension's getMethod(); the event decides whether to keep the method.
		$this->model_setting_event->addEvent('paymentrules', 'catalog/model/extension/payment/*/getMethod/after', 'extension/event/paymentrules/filter');
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('paymentrules');
	}
}

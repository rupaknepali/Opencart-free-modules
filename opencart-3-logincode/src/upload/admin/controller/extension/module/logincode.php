<?php
/**
 * Passwordless Login Code for OpenCart 3: settings and the request log.
 */
class ControllerExtensionModuleLogincode extends Controller {
	private $error = array();

	/**
	 * [default, min, max] for each number setting.
	 */
	private function numbers(): array {
		return array(
			'length'      => array(6, 4, 8),
			'minutes'     => array(10, 1, 60),
			'attempts'    => array(5, 1, 10),
			'email_limit' => array(3, 1, 20),
			'ip_limit'    => array(10, 1, 500)
		);
	}

	public function index(): void {
		$this->load->language('extension/module/logincode');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'extension/module/logincode')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			$settings = array('module_logincode_status' => (int)!empty($this->request->post['module_logincode_status']));

			foreach ($this->numbers() as $key => $number) {
				$value = isset($this->request->post['module_logincode_' . $key]) ? (int)$this->request->post['module_logincode_' . $key] : 0;

				if ($value < $number[1] || $value > $number[2]) {
					$this->error[$key] = $this->language->get('error_' . $key);
				}

				$settings['module_logincode_' . $key] = $value;
			}

			if (!$this->error) {
				$this->model_setting_setting->editSetting('module_logincode', $settings);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('extension/module/logincode', $token, true));
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/logincode', $token, true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/logincode', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_logincode');

		$post = $this->request->server['REQUEST_METHOD'] == 'POST' ? $this->request->post : array();

		$data['module_logincode_status'] = (int)($post ? !empty($post['module_logincode_status']) : (isset($setting['module_logincode_status']) ? $setting['module_logincode_status'] : 0));

		foreach ($this->numbers() as $key => $number) {
			if ($post) {
				$data['module_logincode_' . $key] = isset($post['module_logincode_' . $key]) ? (int)$post['module_logincode_' . $key] : '';
			} else {
				$data['module_logincode_' . $key] = array_key_exists('module_logincode_' . $key, $setting) ? (int)$setting['module_logincode_' . $key] : $number[0];
			}

			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		$this->load->model('extension/module/logincode');

		$data['totals'] = $this->model_extension_module_logincode->getTotals();

		$data['requests'] = array();

		foreach ($this->model_extension_module_logincode->getRequests() as $request) {
			$status = $request['status'];

			if ($status == 'sent' && strtotime($request['date_expire']) < time()) {
				$status = 'expired';
			}

			$data['requests'][] = array(
				'date'     => date($this->language->get('datetime_format'), strtotime($request['date_added'])),
				'email'    => $request['email'],
				'customer' => $request['customer_id'] ? trim($request['firstname'] . ' ' . $request['lastname']) : '',
				'href'     => $request['customer_id'] ? $this->url->link('customer/customer/edit', $token . '&customer_id=' . $request['customer_id'], true) : '',
				'ip'       => $request['ip'],
				'attempts' => (int)$request['attempts'],
				'status'   => $status,
				'label'    => $status == 'expired' ? $this->language->get('text_expired') : $this->language->get('text_status_' . $status)
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/logincode', $data));
	}

	public function install(): void {
		$this->load->model('extension/module/logincode');

		$this->model_extension_module_logincode->install();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('logincode_html');
		$this->model_setting_event->addEvent('logincode_html', 'catalog/view/account/login/after', 'extension/module/logincode/html');
	}

	public function uninstall(): void {
		$this->load->model('extension/module/logincode');

		$this->model_extension_module_logincode->uninstall();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('logincode_html');
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\Logincode\Module;
/**
 * Passwordless Login Code: settings and the request log.
 */
class Logincode extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/logincode/module/logincode';

	/**
	 * [default, min, max] for each number setting.
	 */
	private function numbers(): array {
		return [
			'length'      => [6, 4, 8],
			'minutes'     => [10, 1, 60],
			'attempts'    => [5, 1, 10],
			'email_limit' => [3, 1, 20],
			'ip_limit'    => [10, 1, 500]
		];
	}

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

		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_logincode');

		$data['module_logincode_status'] = (int)($setting['module_logincode_status'] ?? 0);

		foreach ($this->numbers() as $key => [$default]) {
			$data['module_logincode_' . $key] = array_key_exists('module_logincode_' . $key, $setting) ? (int)$setting['module_logincode_' . $key] : $default;
		}

		$this->load->model($this->route);

		$data['totals'] = $this->model_extension_logincode_module_logincode->getTotals();

		$data['requests'] = [];

		foreach ($this->model_extension_logincode_module_logincode->getRequests() as $request) {
			$status = $request['status'];

			if ($status == 'sent' && strtotime($request['date_expire']) < time()) {
				$status = 'expired';
			}

			$data['requests'][] = [
				'date'     => date($this->language->get('datetime_format'), strtotime($request['date_added'])),
				'email'    => $request['email'],
				'customer' => $request['customer_id'] ? trim($request['firstname'] . ' ' . $request['lastname']) : '',
				'href'     => $request['customer_id'] ? $this->url->link('customer/customer.form', $token . '&customer_id=' . $request['customer_id']) : '',
				'ip'       => $request['ip'],
				'attempts' => (int)$request['attempts'],
				'status'   => $status,
				'label'    => $status == 'expired' ? $this->language->get('text_expired') : $this->language->get('text_status_' . $status)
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

		$settings = ['module_logincode_status' => (int)!empty($this->request->post['module_logincode_status'])];

		foreach ($this->numbers() as $key => [$default, $min, $max]) {
			$value = (int)($this->request->post['module_logincode_' . $key] ?? 0);

			if ($value < $min || $value > $max) {
				$json['error'][str_replace('_', '-', $key)] = $this->language->get('error_' . $key);
			}

			$settings['module_logincode_' . $key] = $value;
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_logincode', $settings);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model($this->route);

		$this->model_extension_logincode_module_logincode->install();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('logincode_html');
		$this->model_setting_event->addEvent(['code' => 'logincode_html', 'description' => 'Passwordless Login Code: add the code box to the login page', 'trigger' => 'catalog/view/account/login/after', 'action' => $this->route . '.html', 'status' => 1, 'sort_order' => 0]);
	}

	public function uninstall(): void {
		$this->load->model($this->route);

		$this->model_extension_logincode_module_logincode->uninstall();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('logincode_html');
	}
}

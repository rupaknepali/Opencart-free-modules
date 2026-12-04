<?php
namespace Opencart\Admin\Controller\Extension\Postcodecheck\Module;
/**
 * Postcode Delivery Checker: settings page.
 */
class Postcodecheck extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/postcodecheck/module/postcodecheck';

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

		$defaults = [
			'status'        => 0,
			'title'         => $this->language->get('text_default_title'),
			'rules'         => [
				['postcodes' => "10001-10099\n112*", 'message' => $this->language->get('text_default_rule_1')],
				['postcodes' => '0*, 1*, 2*', 'message' => $this->language->get('text_default_rule_2')]
			],
			'fail'          => $this->language->get('text_default_fail'),
			'shipping_only' => 1,
			'remember'      => 1
		];

		// Config::get() returns '' for settings that were never saved, so read what is actually stored.
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_postcodecheck');

		foreach ($defaults as $key => $value) {
			$data['module_postcodecheck_' . $key] = array_key_exists('module_postcodecheck_' . $key, $saved) ? $saved['module_postcodecheck_' . $key] : $value;
		}

		if (!is_array($data['module_postcodecheck_rules'])) {
			$data['module_postcodecheck_rules'] = [];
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

		$rules = [];

		if (!$json) {
			foreach ((array)($this->request->post['module_postcodecheck_rules'] ?? []) as $row => $rule) {
				$postcodes = trim((string)($rule['postcodes'] ?? ''));
				$message = trim((string)($rule['message'] ?? ''));

				// A fully empty row is a row the admin added and left blank: drop it.
				if ($postcodes === '' && $message === '') {
					continue;
				}

				if ($postcodes === '') {
					$json['error']['rule-' . $row . '-postcodes'] = $this->language->get('error_postcodes');
				}

				if ($message === '') {
					$json['error']['rule-' . $row . '-message'] = $this->language->get('error_message');
				}

				$rules[] = ['postcodes' => $postcodes, 'message' => $message];
			}

			if (!$rules && !empty($this->request->post['module_postcodecheck_status'])) {
				$json['error']['warning'] = $this->language->get('error_rules');
			}
		}

		if (!$json) {
			$post = [
				'module_postcodecheck_status'        => (int)!empty($this->request->post['module_postcodecheck_status']),
				'module_postcodecheck_title'         => trim((string)($this->request->post['module_postcodecheck_title'] ?? '')),
				'module_postcodecheck_rules'         => $rules,
				'module_postcodecheck_fail'          => trim((string)($this->request->post['module_postcodecheck_fail'] ?? '')),
				'module_postcodecheck_shipping_only' => (int)!empty($this->request->post['module_postcodecheck_shipping_only']),
				'module_postcodecheck_remember'      => (int)!empty($this->request->post['module_postcodecheck_remember'])
			];

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_postcodecheck', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->addEvent([
			'code'        => 'postcodecheck',
			'description' => 'Postcode Delivery Checker: box on product pages',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/postcodecheck/module/postcodecheck.product',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('postcodecheck');
	}
}

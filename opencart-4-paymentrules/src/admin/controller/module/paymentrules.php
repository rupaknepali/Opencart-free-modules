<?php
namespace Opencart\Admin\Controller\Extension\Paymentrules\Module;
/**
 * Payment Method Rules: show a payment method only for chosen customer groups, order totals,
 * shipping methods and products.
 */
class Paymentrules extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/paymentrules/module/paymentrules';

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

		$data['module_paymentrules_status'] = (int)$this->config->get('module_paymentrules_status');

		$rules = $this->config->get('module_paymentrules_rule');

		$data['rules'] = [];

		foreach (is_array($rules) ? $rules : [] as $rule) {
			$data['rules'][] = $rule + ['payment' => '', 'customer_group' => [], 'total_min' => '', 'total_max' => '', 'shipping' => [], 'category' => [], 'note' => ''];
		}

		$this->load->model('setting/extension');

		// Installed payment methods
		$data['payments'] = [];

		foreach ($this->model_setting_extension->getExtensionsByType('payment') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/payment/' . $extension['code'], $extension['code']);

			$data['payments'][] = [
				'code' => $extension['code'],
				'name' => strip_tags($this->language->get($extension['code'] . '_heading_title'))
			];
		}

		// Installed shipping methods
		$data['shippings'] = [];

		foreach ($this->model_setting_extension->getExtensionsByType('shipping') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/shipping/' . $extension['code'], $extension['code']);

			$data['shippings'][] = [
				'code' => $extension['code'],
				'name' => strip_tags($this->language->get($extension['code'] . '_heading_title'))
			];
		}

		// Loading other extensions' language files can overwrite shared keys, so reload ours last.
		$this->load->language($this->route);

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('catalog/category');

		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name', 'start' => 0, 'limit' => 1000]);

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
			foreach ((array)($this->request->post['rule'] ?? []) as $key => $rule) {
				$payment = preg_replace('/[^a-z0-9_]/', '', (string)($rule['payment'] ?? ''));

				if (!$payment) {
					$json['error']['rule-' . $key] = $this->language->get('error_payment');

					continue;
				}

				$min = trim((string)($rule['total_min'] ?? ''));
				$max = trim((string)($rule['total_max'] ?? ''));

				if (($min !== '' && !is_numeric($min)) || ($max !== '' && !is_numeric($max)) || ($min !== '' && $max !== '' && (float)$max < (float)$min)) {
					$json['error']['rule-' . $key] = $this->language->get('error_total');

					continue;
				}

				$rules[] = [
					'payment'        => $payment,
					'customer_group' => array_values(array_map('intval', (array)($rule['customer_group'] ?? []))),
					'total_min'      => $min === '' ? '' : (float)$min,
					'total_max'      => $max === '' ? '' : (float)$max,
					'shipping'       => array_values(array_map(fn($code) => preg_replace('/[^a-z0-9_]/', '', (string)$code), (array)($rule['shipping'] ?? []))),
					'category'       => array_values(array_map('intval', (array)($rule['category'] ?? []))),
					'note'           => trim((string)($rule['note'] ?? ''))
				];
			}

			if (isset($json['error'])) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_paymentrules', [
				'module_paymentrules_status' => (int)!empty($this->request->post['module_paymentrules_status']),
				'module_paymentrules_rule'   => $rules
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->addEvent([
			'code'        => 'paymentrules',
			'description' => 'Payment Method Rules: hide payment methods that do not match a rule',
			'trigger'     => 'catalog/model/checkout/payment_method.getMethods/after',
			'action'      => 'extension/paymentrules/event/paymentrules.filter',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('paymentrules');
	}
}

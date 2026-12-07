<?php
namespace Opencart\Admin\Controller\Extension\Unpaidcancel\Module;
/**
 * Auto-Cancel Unpaid Orders: remind customers who chose bank transfer, cheque and similar methods, then cancel
 * the order if it is still unpaid after a number of days.
 */
class Unpaidcancel extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/unpaidcancel/module/unpaidcancel';

	private function defaults(): array {
		return [
			'module_unpaidcancel_status'        => 0,
			'module_unpaidcancel_methods'       => ['bank_transfer', 'cheque'],
			'module_unpaidcancel_statuses'      => [(int)$this->config->get('config_order_status_id')],
			'module_unpaidcancel_remind'        => 2,
			'module_unpaidcancel_cancel'        => 5,
			'module_unpaidcancel_cancel_status' => 7,
			'module_unpaidcancel_notify'        => 1,
			'module_unpaidcancel_auto'          => 1,
			'module_unpaidcancel_remind_text'   => '',
			'module_unpaidcancel_cancel_text'   => '',
			'module_unpaidcancel_key'           => ''
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_unpaidcancel');

		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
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

		$setting = $this->setting();

		$data += $setting;

		// Installed payment methods, with their names.
		$this->load->model('setting/extension');

		$data['payment_methods'] = [];

		foreach ($this->model_setting_extension->getExtensionsByType('payment') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/payment/' . $extension['code'], 'payment_' . $extension['code']);

			$data['payment_methods'][] = ['code' => $extension['code'], 'name' => $this->language->get('payment_' . $extension['code'] . '_heading_title')];
		}

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['placeholder_remind'] = $this->language->get('text_remind_default');
		$data['placeholder_cancel'] = $this->language->get('text_cancel_default');

		$data['cron'] = HTTP_CATALOG . 'index.php?route=extension/unpaidcancel/module/unpaidcancel.run&key=' . $setting['module_unpaidcancel_key'];
		$data['last'] = (int)$this->config->get('module_unpaidcancel_last') ? date($this->language->get('datetime_format'), (int)$this->config->get('module_unpaidcancel_last')) : $this->language->get('text_never');

		// What the next run would do.
		$this->load->model('extension/unpaidcancel/module/unpaidcancel');

		$data['due'] = [];

		foreach ($this->model_extension_unpaidcancel_module_unpaidcancel->getDue($setting, 100) as $order) {
			$data['due'][] = [
				'order_id' => $order['order_id'],
				'customer' => $order['firstname'] . ' ' . $order['lastname'],
				'total'    => $this->currency->format((float)$order['total'], $order['currency_code'], (float)$order['currency_value']),
				'payment'  => $order['payment_code'],
				'age'      => sprintf($this->language->get('text_age'), floor($order['hours'] / 24), $order['hours'] % 24),
				'action'   => $this->language->get('text_action_' . $order['action']),
				'href'     => $this->url->link('sale/order.info', $token . '&order_id=' . $order['order_id'])
			];
		}

		$data['logs'] = [];

		foreach ($this->model_extension_unpaidcancel_module_unpaidcancel->getLog() as $log) {
			$data['logs'][] = [
				'order_id' => $log['order_id'],
				'customer' => trim($log['firstname'] . ' ' . $log['lastname']),
				'action'   => $this->language->get('text_action_' . $log['action']),
				'date'     => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'href'     => $this->url->link('sale/order.info', $token . '&order_id=' . $log['order_id'])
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

		$remind = (int)($post['module_unpaidcancel_remind'] ?? 0);
		$cancel = (int)($post['module_unpaidcancel_cancel'] ?? 0);

		if ($cancel < 1 || $cancel > 365) {
			$json['error']['cancel'] = $this->language->get('error_cancel');
		} elseif ($remind < 0 || ($remind && $remind >= $cancel)) {
			$json['error']['remind'] = $this->language->get('error_remind');
		}

		if (empty($post['module_unpaidcancel_methods'])) {
			$json['error']['methods'] = $this->language->get('error_methods');
		}

		if (empty($post['module_unpaidcancel_statuses'])) {
			$json['error']['statuses'] = $this->language->get('error_statuses');
		} elseif (in_array((int)($post['module_unpaidcancel_cancel_status'] ?? 0), array_map('intval', (array)$post['module_unpaidcancel_statuses']))) {
			$json['error']['cancel_status'] = $this->language->get('error_cancel_status');
		}

		if (!$json) {
			$setting = $this->setting();

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_unpaidcancel', [
				'module_unpaidcancel_status'        => (int)!empty($post['module_unpaidcancel_status']),
				'module_unpaidcancel_methods'       => array_values(array_map('strval', (array)$post['module_unpaidcancel_methods'])),
				'module_unpaidcancel_statuses'      => array_values(array_map('intval', (array)$post['module_unpaidcancel_statuses'])),
				'module_unpaidcancel_remind'        => $remind,
				'module_unpaidcancel_cancel'        => $cancel,
				'module_unpaidcancel_cancel_status' => (int)$post['module_unpaidcancel_cancel_status'],
				'module_unpaidcancel_notify'        => (int)!empty($post['module_unpaidcancel_notify']),
				'module_unpaidcancel_auto'          => (int)!empty($post['module_unpaidcancel_auto']),
				'module_unpaidcancel_remind_text'   => mb_substr(trim((string)($post['module_unpaidcancel_remind_text'] ?? '')), 0, 1000),
				'module_unpaidcancel_cancel_text'   => mb_substr(trim((string)($post['module_unpaidcancel_cancel_text'] ?? '')), 0, 1000),
				'module_unpaidcancel_key'           => $setting['module_unpaidcancel_key'] ?: oc_token(32),
				'module_unpaidcancel_last'          => (int)$this->config->get('module_unpaidcancel_last')
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/unpaidcancel/module/unpaidcancel');

		$this->model_extension_unpaidcancel_module_unpaidcancel->install();

		// The secret key for the cron URL.
		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_unpaidcancel', ['module_unpaidcancel_key' => oc_token(32)]);

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('unpaidcancel_auto');
		$this->model_setting_event->addEvent(['code' => 'unpaidcancel_auto', 'description' => 'Auto-Cancel Unpaid Orders: run once an hour on a store visit', 'trigger' => 'catalog/controller/common/footer/before', 'action' => 'extension/unpaidcancel/module/unpaidcancel.auto', 'status' => 1, 'sort_order' => 0]);
	}

	public function uninstall(): void {
		$this->load->model('extension/unpaidcancel/module/unpaidcancel');

		$this->model_extension_unpaidcancel_module_unpaidcancel->uninstall();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('unpaidcancel_auto');
	}
}

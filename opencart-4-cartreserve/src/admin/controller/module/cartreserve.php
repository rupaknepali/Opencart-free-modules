<?php
namespace Opencart\Admin\Controller\Extension\Cartreserve\Module;
/**
 * Cart Stock Reservation: settings and the list of current holds.
 */
class Cartreserve extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/cartreserve/module/cartreserve';

	private function defaults(): array {
		return [
			'module_cartreserve_status'       => 0,
			'module_cartreserve_minutes'      => 15,
			'module_cartreserve_threshold'    => 10,
			'module_cartreserve_show_cart'    => 1,
			'module_cartreserve_show_product' => 1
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
		$data['release'] = html_entity_decode($this->url->link($this->route . '.release', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_cartreserve');

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? (int)$setting[$key] : $value;
		}

		$this->load->model($this->route);

		$data['holds'] = [];

		foreach ($this->model_extension_cartreserve_module_cartreserve->getHolds() as $hold) {
			$data['holds'][] = [
				'session_id' => $hold['session_id'],
				'product_id' => $hold['product_id'],
				'name'       => $hold['name'],
				'href'       => $this->url->link('catalog/product.form', $token . '&product_id=' . $hold['product_id']),
				'quantity'   => (int)$hold['quantity'],
				'stock'      => (int)$hold['stock'],
				'shopper'    => $hold['customer_id'] ? trim($hold['firstname'] . ' ' . $hold['lastname']) : $this->language->get('text_guest'),
				'left'       => sprintf('%d:%02d', intdiv((int)$hold['seconds'], 60), (int)$hold['seconds'] % 60)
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

		$minutes = (int)($this->request->post['module_cartreserve_minutes'] ?? 0);
		$threshold = (int)($this->request->post['module_cartreserve_threshold'] ?? -1);

		if ($minutes < 1 || $minutes > 120) {
			$json['error']['minutes'] = $this->language->get('error_minutes');
		}

		if ($threshold < 0) {
			$json['error']['threshold'] = $this->language->get('error_threshold');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_cartreserve', [
				'module_cartreserve_status'       => (int)!empty($this->request->post['module_cartreserve_status']),
				'module_cartreserve_minutes'      => $minutes,
				'module_cartreserve_threshold'    => $threshold,
				'module_cartreserve_show_cart'    => (int)!empty($this->request->post['module_cartreserve_show_cart']),
				'module_cartreserve_show_product' => (int)!empty($this->request->post['module_cartreserve_show_product'])
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function release(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model($this->route);

			$this->model_extension_cartreserve_module_cartreserve->release((string)($this->request->post['session_id'] ?? ''), (int)($this->request->post['product_id'] ?? 0));

			$json['success'] = $this->language->get('text_released');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			['cartreserve_add', 'catalog/controller/checkout/cart.add/before', 'add'],
			['cartreserve_added', 'catalog/controller/checkout/cart.add/after', 'added'],
			['cartreserve_edit', 'catalog/controller/checkout/cart.edit/before', 'edit'],
			['cartreserve_edited', 'catalog/controller/checkout/cart.edit/after', 'sync'],
			['cartreserve_removed', 'catalog/controller/checkout/cart.remove/after', 'sync'],
			['cartreserve_minicart', 'catalog/controller/common/cart.remove/after', 'sync'],
			['cartreserve_notice', 'catalog/view/checkout/cart_list/after', 'notice'],
			['cartreserve_confirm', 'catalog/view/checkout/confirm/before', 'confirm'],
			['cartreserve_payment', 'catalog/controller/extension/*/payment/*/before', 'payment'],
			['cartreserve_success', 'catalog/controller/checkout/success/before', 'release'],
			// After other extensions that rewrite the stock text (sort order 0), so the note is added to theirs.
			['cartreserve_product', 'catalog/view/product/product/before', 'product', 10],
			['cartreserve_product_html', 'catalog/view/product/product/after', 'productHtml']
		];
	}

	public function install(): void {
		$this->load->model($this->route);

		$this->model_extension_cartreserve_module_cartreserve->install();

		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
			$this->model_setting_event->addEvent(['code' => $event[0], 'description' => 'Cart Stock Reservation', 'trigger' => $event[1], 'action' => 'extension/cartreserve/module/cartreserve.' . $event[2], 'status' => 1, 'sort_order' => $event[3] ?? 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model($this->route);

		$this->model_extension_cartreserve_module_cartreserve->uninstall();

		$this->load->model('setting/event');

		foreach ($this->events() as [$code]) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

<?php
/**
 * Cart Stock Reservation for OpenCart 3: settings and the list of current holds.
 */
class ControllerExtensionModuleCartreserve extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_cartreserve_status'       => 0,
			'module_cartreserve_minutes'      => 15,
			'module_cartreserve_threshold'    => 10,
			'module_cartreserve_show_cart'    => 1,
			'module_cartreserve_show_product' => 1
		);
	}

	public function index(): void {
		$this->load->language('extension/module/cartreserve');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->model('setting/setting');

		$post = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$post = array(
				'module_cartreserve_status'       => (int)!empty($this->request->post['module_cartreserve_status']),
				'module_cartreserve_minutes'      => isset($this->request->post['module_cartreserve_minutes']) ? (int)$this->request->post['module_cartreserve_minutes'] : 0,
				'module_cartreserve_threshold'    => isset($this->request->post['module_cartreserve_threshold']) ? (int)$this->request->post['module_cartreserve_threshold'] : -1,
				'module_cartreserve_show_cart'    => (int)!empty($this->request->post['module_cartreserve_show_cart']),
				'module_cartreserve_show_product' => (int)!empty($this->request->post['module_cartreserve_show_product'])
			);

			if (!$this->user->hasPermission('modify', 'extension/module/cartreserve')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			if ($post['module_cartreserve_minutes'] < 1 || $post['module_cartreserve_minutes'] > 120) {
				$this->error['minutes'] = $this->language->get('error_minutes');
			}

			if ($post['module_cartreserve_threshold'] < 0) {
				$this->error['threshold'] = $this->language->get('error_threshold');
			}

			if (!$this->error) {
				$this->model_setting_setting->editSetting('module_cartreserve', $post);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('extension/module/cartreserve', $token, true));
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/cartreserve', $token, true))
		);

		foreach (array('warning', 'minutes', 'threshold') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/cartreserve', $token, true);
		$data['release'] = html_entity_decode($this->url->link('extension/module/cartreserve/release', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_cartreserve');

		foreach ($this->defaults() as $key => $value) {
			if ($post) {
				$data[$key] = $post[$key];
			} else {
				$data[$key] = array_key_exists($key, $setting) ? (int)$setting[$key] : $value;
			}
		}

		$this->load->model('extension/module/cartreserve');

		$data['holds'] = array();

		foreach ($this->model_extension_module_cartreserve->getHolds() as $hold) {
			$data['holds'][] = array(
				'session_id' => $hold['session_id'],
				'product_id' => $hold['product_id'],
				'name'       => $hold['name'],
				'href'       => $this->url->link('catalog/product/edit', $token . '&product_id=' . $hold['product_id'], true),
				'quantity'   => (int)$hold['quantity'],
				'stock'      => (int)$hold['stock'],
				'shopper'    => $hold['customer_id'] ? trim($hold['firstname'] . ' ' . $hold['lastname']) : $this->language->get('text_guest'),
				'left'       => sprintf('%d:%02d', intdiv((int)$hold['seconds'], 60), (int)$hold['seconds'] % 60)
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/cartreserve', $data));
	}

	public function release(): void {
		$this->load->language('extension/module/cartreserve');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/cartreserve')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/module/cartreserve');

			$this->model_extension_module_cartreserve->release(isset($this->request->post['session_id']) ? (string)$this->request->post['session_id'] : '', isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0);

			$json['success'] = $this->language->get('text_released');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return array(
			array('cartreserve_add', 'catalog/controller/checkout/cart/add/before', 'add'),
			array('cartreserve_added', 'catalog/controller/checkout/cart/add/after', 'added'),
			array('cartreserve_edit', 'catalog/controller/checkout/cart/edit/before', 'edit'),
			array('cartreserve_removed', 'catalog/controller/checkout/cart/remove/after', 'removed'),
			array('cartreserve_notice', 'catalog/view/checkout/cart/after', 'notice'),
			array('cartreserve_confirm', 'catalog/view/checkout/confirm/before', 'confirm'),
			array('cartreserve_payment', 'catalog/controller/extension/payment/*/before', 'payment'),
			array('cartreserve_success', 'catalog/controller/checkout/success/before', 'release'),
			// After other extensions that rewrite the stock text (sort order 0), so the note is added to theirs.
			array('cartreserve_product', 'catalog/view/product/product/before', 'product', 10),
			array('cartreserve_product_html', 'catalog/view/product/product/after', 'productHtml')
		);
	}

	public function install(): void {
		$this->load->model('extension/module/cartreserve');

		$this->model_extension_module_cartreserve->install();

		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
			$this->model_setting_event->addEvent($event[0], $event[1], 'extension/module/cartreserve/' . $event[2], 1, isset($event[3]) ? $event[3] : 0);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/module/cartreserve');

		$this->model_extension_module_cartreserve->uninstall();

		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
		}
	}
}

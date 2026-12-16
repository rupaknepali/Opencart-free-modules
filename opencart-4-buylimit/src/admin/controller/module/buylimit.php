<?php
namespace Opencart\Admin\Controller\Extension\Buylimit\Module;
/**
 * Purchase Limit per Customer: settings and the per-product rules.
 */
class Buylimit extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/buylimit/module/buylimit';

	// Canceled, Denied, Failed, Refunded, Reversed, Chargeback, Expired and Voided in a standard install.
	private const IGNORE = [7, 8, 10, 11, 12, 13, 14, 16];

	private function defaults(): array {
		return [
			'module_buylimit_status' => 0,
			'module_buylimit_notice' => 1,
			'module_buylimit_ignore' => self::IGNORE
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_buylimit');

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
		$data['add_rule'] = html_entity_decode($this->url->link($this->route . '.addRule', $token), ENT_QUOTES, 'UTF-8');
		$data['delete_rule'] = html_entity_decode($this->url->link($this->route . '.deleteRule', $token), ENT_QUOTES, 'UTF-8');
		$data['rule_list'] = html_entity_decode($this->url->link($this->route . '.rules', $token), ENT_QUOTES, 'UTF-8');
		$data['autocomplete'] = html_entity_decode($this->url->link('catalog/product.autocomplete', $token), ENT_QUOTES, 'UTF-8');

		$data += $this->setting();

		$data['module_buylimit_ignore'] = array_map('intval', (array)$data['module_buylimit_ignore']);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$data['rules'] = $this->getRules();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	private function getRules(): string {
		$this->load->language($this->route);

		$this->load->model('extension/buylimit/module/buylimit');

		$model = $this->model_extension_buylimit_module_buylimit;

		$ignore = (array)$this->setting()['module_buylimit_ignore'];

		$data['rules'] = [];

		foreach ($model->getRules() as $rule) {
			$ordered = $model->getOrdered((int)$rule['product_id'], (int)$rule['days'], $ignore);

			$data['rules'][] = [
				'rule_id'   => $rule['rule_id'],
				'name'      => $rule['name'],
				'href'      => $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $rule['product_id']),
				'limit'     => sprintf($this->language->get('text_rule'), $rule['quantity'], $rule['days']),
				'ordered'   => sprintf($this->language->get('text_ordered'), $ordered['units'], $ordered['customers'])
			];
		}

		return $this->load->view('extension/buylimit/module/buylimit_rules', $data + ['text_no_rules' => $this->language->get('text_no_rules'), 'button_remove' => $this->language->get('button_remove')]);
	}

	public function rules(): void {
		$this->response->setOutput($this->getRules());
	}

	public function addRule(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$product_id = (int)($this->request->post['product_id'] ?? 0);
		$quantity = (int)($this->request->post['quantity'] ?? 0);
		$days = (int)($this->request->post['days'] ?? 0);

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
			$this->load->model('extension/buylimit/module/buylimit');

			$this->model_extension_buylimit_module_buylimit->addRule($product_id, $quantity, $days);

			$json['success'] = $this->language->get('text_rule_added');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRule(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/buylimit/module/buylimit');

			$this->model_extension_buylimit_module_buylimit->deleteRule((int)($this->request->get['rule_id'] ?? 0));

			$json['success'] = $this->language->get('text_rule_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$post = $this->request->post;

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_buylimit', [
				'module_buylimit_status' => (int)!empty($post['module_buylimit_status']),
				'module_buylimit_notice' => (int)!empty($post['module_buylimit_notice']),
				'module_buylimit_ignore' => array_values(array_filter(array_map('intval', (array)($post['module_buylimit_ignore'] ?? []))))
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/buylimit/module/buylimit');

		$this->model_extension_buylimit_module_buylimit->install();

		$this->load->model('setting/event');

		$events = [
			['buylimit_add', 'catalog/controller/checkout/cart.add/before', 'add', 'Purchase Limit per Customer: check the quantity added to the cart'],
			['buylimit_edit', 'catalog/controller/checkout/cart.edit/before', 'edit', 'Purchase Limit per Customer: check a changed cart quantity'],
			['buylimit_confirm', 'catalog/view/checkout/confirm/before', 'confirm', 'Purchase Limit per Customer: hide the payment button while over a limit'],
			['buylimit_payment', 'catalog/controller/extension/*/payment/*/before', 'payment', 'Purchase Limit per Customer: check again when the payment is confirmed'],
			['buylimit_product', 'catalog/view/product/product/before', 'product', 'Purchase Limit per Customer: show the limit on the product page'],
			['buylimit_product_html', 'catalog/view/product/product/after', 'productHtml', 'Purchase Limit per Customer: a place for the limit message on the product page']
		];

		foreach ($events as [$code, $trigger, $method, $description]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent(['code' => $code, 'description' => $description, 'trigger' => $trigger, 'action' => $this->route . '.' . $method, 'status' => 1, 'sort_order' => 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/buylimit/module/buylimit');

		$this->model_extension_buylimit_module_buylimit->uninstall();

		$this->load->model('setting/event');

		foreach (['buylimit_add', 'buylimit_edit', 'buylimit_confirm', 'buylimit_payment', 'buylimit_product', 'buylimit_product_html'] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

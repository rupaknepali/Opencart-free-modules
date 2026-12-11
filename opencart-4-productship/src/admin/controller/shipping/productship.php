<?php
namespace Opencart\Admin\Controller\Extension\Productship\Shipping;
/**
 * Per-Product Shipping: every product can have its own shipping cost for the first unit and for each extra
 * unit. The checkout adds them up. Products without their own cost use the default cost.
 */
class Productship extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/productship/shipping/productship';

	private function defaults(): array {
		return [
			'shipping_productship_default'     => '',
			'shipping_productship_handling'    => '',
			'shipping_productship_free'        => '',
			'shipping_productship_tax_class_id' => 0,
			'shipping_productship_geo_zone_id' => 0,
			'shipping_productship_status'      => 0,
			'shipping_productship_sort_order'  => ''
		];
	}

	/**
	 * '' => null (not set), a number of 0 or more => float, anything else => false.
	 */
	private function amount(mixed $value): float|null|false {
		$value = trim((string)$value);

		if ($value === '') {
			return null;
		}

		if (!is_numeric($value) || (float)$value < 0) {
			return false;
		}

		return round((float)$value, 4);
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=shipping');

		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('shipping_productship');

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$this->load->model($this->route);

		$model = $this->model_extension_productship_shipping_productship;

		$data['products'] = [];

		foreach ($model->getProducts() as $product) {
			$data['products'][] = [
				'name'       => $product['name'],
				'model'      => $product['model'],
				'cost'       => $this->currency->format((float)$product['cost'], $this->config->get('config_currency')),
				'additional' => $product['additional'] === null ? $this->language->get('text_same') : $this->currency->format((float)$product['additional'], $this->config->get('config_currency')),
				'shipping'   => (bool)$product['shipping'],
				'variant'    => (bool)$product['master_id'],
				'href'       => $this->url->link('catalog/product.form', $token . '&product_id=' . $product['product_id'])
			];
		}

		$data['total'] = $model->getTotalProducts();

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

		$amounts = [];

		foreach (['default', 'handling', 'free'] as $key) {
			$amounts[$key] = $this->amount($this->request->post['shipping_productship_' . $key] ?? '');

			if ($amounts[$key] === false) {
				$json['error'][$key] = $this->language->get('error_amount');
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('shipping_productship', [
				'shipping_productship_default'      => $amounts['default'] === null ? '' : $amounts['default'],
				'shipping_productship_handling'     => $amounts['handling'] === null ? '' : $amounts['handling'],
				'shipping_productship_free'         => $amounts['free'] === null ? '' : $amounts['free'],
				'shipping_productship_tax_class_id' => (int)($this->request->post['shipping_productship_tax_class_id'] ?? 0),
				'shipping_productship_geo_zone_id'  => (int)($this->request->post['shipping_productship_geo_zone_id'] ?? 0),
				'shipping_productship_status'       => (int)!empty($this->request->post['shipping_productship_status']),
				'shipping_productship_sort_order'   => (int)($this->request->post['shipping_productship_sort_order'] ?? 0)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event admin/view/catalog/product_form/after: the two cost fields under "Requires Shipping".
	 */
	public function form(string &$route, array &$args, mixed &$output): void {
		$position = strpos($output, '<label for="input-length"');

		$position = $position !== false ? strrpos(substr($output, 0, $position), '<div class="row mb-3">') : false;

		if ($position === false) {
			return;
		}

		$this->load->language($this->route, 'productship');

		$cost = [];

		if (!empty($args['product_id'])) {
			$this->load->model($this->route);

			$cost = $this->model_extension_productship_shipping_productship->getCost((int)$args['product_id']);
		}

		$data['cost'] = $cost ? (float)$cost['cost'] : '';
		$data['additional'] = $cost && $cost['additional'] !== null ? (float)$cost['additional'] : '';
		$data['entry_cost'] = $this->language->get('productship_entry_product_cost');
		$data['entry_additional'] = $this->language->get('productship_entry_product_additional');
		$data['help'] = $this->language->get(!empty($args['master_id']) ? 'productship_help_variant' : 'productship_help_product');
		$data['currency'] = $this->config->get('config_currency');

		$output = substr_replace($output, $this->load->view('extension/productship/shipping/productship_field', $data), $position, 0);
	}

	/**
	 * Event admin/controller/catalog/product.save/before: a wrong amount stops the save with a field error.
	 */
	public function validate(string &$route, array &$args): void {
		if (!isset($this->request->post['productship_cost'])) {
			return;
		}

		foreach (['cost', 'additional'] as $key) {
			if ($this->amount($this->request->post['productship_' . $key] ?? '') === false) {
				$route = $this->route . '.invalid';

				return;
			}
		}
	}

	public function invalid(): void {
		$this->load->language($this->route);

		$json = ['error' => ['warning' => $this->language->get('error_warning')]];

		foreach (['cost', 'additional'] as $key) {
			if ($this->amount($this->request->post['productship_' . $key] ?? '') === false) {
				$json['error']['productship_' . $key] = $this->language->get('error_amount');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event admin/controller/catalog/product.save/after: store the cost once the product itself was saved.
	 */
	public function saveProduct(string &$route, array &$args, mixed &$output): void {
		if (!isset($this->request->post['productship_cost'])) {
			return;
		}

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!is_array($json) || empty($json['success'])) {
			return;
		}

		// A new product's ID is only in the answer.
		$product_id = (int)($this->request->post['product_id'] ?? 0) ?: (int)($json['product_id'] ?? 0);

		if (!$product_id) {
			return;
		}

		$cost = $this->amount($this->request->post['productship_cost']);
		$additional = $this->amount($this->request->post['productship_additional'] ?? '');

		$this->load->model($this->route);

		$this->model_extension_productship_shipping_productship->setCost($product_id, $cost === false ? null : $cost, $additional === false ? null : $additional);
	}

	/**
	 * Event admin/model/catalog/product.copyProduct/after
	 */
	public function copy(string &$route, array &$args, mixed &$output): void {
		if ($output) {
			$this->load->model($this->route);

			$this->model_extension_productship_shipping_productship->copyCost((int)$args[0], (int)$output);
		}
	}

	/**
	 * Event admin/model/catalog/product.deleteProduct/after
	 */
	public function delete(string &$route, array &$args, mixed &$output): void {
		$this->load->model($this->route);

		$this->model_extension_productship_shipping_productship->deleteCost((int)$args[0]);
	}

	private function events(): array {
		return [
			['productship_form', 'admin/view/catalog/product_form/after', 'form'],
			['productship_validate', 'admin/controller/catalog/product.save/before', 'validate'],
			['productship_save', 'admin/controller/catalog/product.save/after', 'saveProduct'],
			['productship_copy', 'admin/model/catalog/product.copyProduct/after', 'copy'],
			['productship_delete', 'admin/model/catalog/product.deleteProduct/after', 'delete']
		];
	}

	public function install(): void {
		$this->load->model($this->route);

		$this->model_extension_productship_shipping_productship->install();

		$this->load->model('setting/event');

		foreach ($this->events() as [$code, $trigger, $method]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent(['code' => $code, 'description' => 'Per-Product Shipping', 'trigger' => $trigger, 'action' => $this->route . '.' . $method, 'status' => 1, 'sort_order' => 0]);
		}
	}

	/**
	 * The cost table stays, so a reinstall keeps the costs typed into every product.
	 */
	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach ($this->events() as [$code]) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

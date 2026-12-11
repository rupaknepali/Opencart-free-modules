<?php
/**
 * Per-Product Shipping for OpenCart 3: every product can have its own shipping cost for the first unit and for
 * each extra unit. The checkout adds them up. Products without their own cost use the default cost.
 */
class ControllerExtensionShippingProductship extends Controller {
	private $error = array();

	private static $max_product_id = 0;

	private function defaults(): array {
		return array(
			'shipping_productship_default'      => '',
			'shipping_productship_handling'     => '',
			'shipping_productship_free'         => '',
			'shipping_productship_tax_class_id' => 0,
			'shipping_productship_geo_zone_id'  => 0,
			'shipping_productship_status'       => 0,
			'shipping_productship_sort_order'   => ''
		);
	}

	/**
	 * '' => null (not set), a number of 0 or more => float, anything else => false.
	 */
	private function amount($value) {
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
		$this->load->language('extension/shipping/productship');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->model('setting/setting');

		$post = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			if (!$this->user->hasPermission('modify', 'extension/shipping/productship')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			$amounts = array();

			foreach (array('default', 'handling', 'free') as $key) {
				$amounts[$key] = $this->amount(isset($this->request->post['shipping_productship_' . $key]) ? $this->request->post['shipping_productship_' . $key] : '');

				if ($amounts[$key] === false) {
					$this->error[$key] = $this->language->get('error_amount');
				}
			}

			$post = array(
				'shipping_productship_default'      => isset($this->request->post['shipping_productship_default']) ? $this->request->post['shipping_productship_default'] : '',
				'shipping_productship_handling'     => isset($this->request->post['shipping_productship_handling']) ? $this->request->post['shipping_productship_handling'] : '',
				'shipping_productship_free'         => isset($this->request->post['shipping_productship_free']) ? $this->request->post['shipping_productship_free'] : '',
				'shipping_productship_tax_class_id' => isset($this->request->post['shipping_productship_tax_class_id']) ? (int)$this->request->post['shipping_productship_tax_class_id'] : 0,
				'shipping_productship_geo_zone_id'  => isset($this->request->post['shipping_productship_geo_zone_id']) ? (int)$this->request->post['shipping_productship_geo_zone_id'] : 0,
				'shipping_productship_status'       => (int)!empty($this->request->post['shipping_productship_status']),
				'shipping_productship_sort_order'   => isset($this->request->post['shipping_productship_sort_order']) ? (int)$this->request->post['shipping_productship_sort_order'] : 0
			);

			if ($this->error && !isset($this->error['warning'])) {
				$this->error['warning'] = $this->language->get('error_warning');
			}

			if (!$this->error) {
				foreach ($amounts as $key => $value) {
					$post['shipping_productship_' . $key] = $value === null ? '' : $value;
				}

				$this->model_setting_setting->editSetting('shipping_productship', $post);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('marketplace/extension', $token . '&type=shipping', true));
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/shipping/productship', $token, true))
		);

		foreach (array('warning', 'default', 'handling', 'free') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		$data['action'] = $this->url->link('extension/shipping/productship', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=shipping', true);

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('shipping_productship');

		foreach ($this->defaults() as $key => $value) {
			if ($post) {
				$data[$key] = $post[$key];
			} else {
				$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
			}
		}

		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$this->load->model('extension/shipping/productship');

		$data['products'] = array();

		foreach ($this->model_extension_shipping_productship->getProducts() as $product) {
			$data['products'][] = array(
				'name'       => $product['name'],
				'model'      => $product['model'],
				'cost'       => $this->currency->format((float)$product['cost'], $this->config->get('config_currency')),
				'additional' => $product['additional'] === null ? $this->language->get('text_same') : $this->currency->format((float)$product['additional'], $this->config->get('config_currency')),
				'shipping'   => (bool)$product['shipping'],
				'href'       => $this->url->link('catalog/product/edit', $token . '&product_id=' . $product['product_id'], true)
			);
		}

		$data['total'] = $this->model_extension_shipping_productship->getTotalProducts();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/shipping/productship', $data));
	}

	/**
	 * Event admin/view/catalog/product_form/after: the two cost fields under "Requires Shipping".
	 */
	public function form(&$route, &$args, &$output) {
		$position = strpos($output, '<label class="col-sm-2 control-label" for="input-date-available"');

		$position = $position !== false ? strrpos(substr($output, 0, $position), '<div class="form-group">') : false;

		if ($position === false) {
			return;
		}

		$this->load->language('extension/shipping/productship', 'productship');

		$language = $this->language->get('productship');

		$cost = array();

		if (!empty($this->request->get['product_id'])) {
			$this->load->model('extension/shipping/productship');

			$cost = $this->model_extension_shipping_productship->getCost((int)$this->request->get['product_id']);
		}

		// After a failed save the form shows what was typed.
		if (isset($this->request->post['productship_cost'])) {
			$data['cost'] = $this->request->post['productship_cost'];
			$data['additional'] = isset($this->request->post['productship_additional']) ? $this->request->post['productship_additional'] : '';
		} else {
			$data['cost'] = $cost ? (float)$cost['cost'] : '';
			$data['additional'] = $cost && $cost['additional'] !== null ? (float)$cost['additional'] : '';
		}

		$data['entry_cost'] = $language->get('entry_product_cost');
		$data['entry_additional'] = $language->get('entry_product_additional');
		$data['help'] = $language->get('help_product');
		$data['error_amount'] = $language->get('error_amount');
		$data['currency'] = $this->config->get('config_currency');

		$output = substr_replace($output, $this->load->view('extension/shipping/productship_field', $data), $position, 0);
	}

	/**
	 * Store the cost from the product form. A wrong amount (the browser normally stops it) leaves the cost as it was.
	 */
	private function store(int $product_id, array $data): void {
		if (!$product_id || !array_key_exists('productship_cost', $data)) {
			return;
		}

		$cost = $this->amount($data['productship_cost']);
		$additional = $this->amount(isset($data['productship_additional']) ? $data['productship_additional'] : '');

		if ($cost === false || $additional === false) {
			return;
		}

		$this->load->model('extension/shipping/productship');

		$this->model_extension_shipping_productship->setCost($product_id, $cost, $additional);
	}

	/**
	 * Event admin/model/catalog/product/addProduct/after
	 */
	public function added(&$route, &$args, &$output) {
		$this->store((int)$output, isset($args[0]) ? (array)$args[0] : array());
	}

	/**
	 * Event admin/model/catalog/product/editProduct/after
	 */
	public function edited(&$route, &$args, &$output) {
		$this->store(isset($args[0]) ? (int)$args[0] : 0, isset($args[1]) ? (array)$args[1] : array());
	}

	/**
	 * Event admin/model/catalog/product/copyProduct/before: OpenCart 3 does not return the new product ID, so
	 * remember the highest ID before the copy.
	 */
	public function beforeCopy(&$route, &$args) {
		$this->load->model('extension/shipping/productship');

		self::$max_product_id = $this->model_extension_shipping_productship->getMaxProductId();
	}

	/**
	 * Event admin/model/catalog/product/copyProduct/after
	 */
	public function copied(&$route, &$args, &$output) {
		$this->load->model('extension/shipping/productship');

		foreach ($this->model_extension_shipping_productship->getProductIdsAbove(self::$max_product_id) as $product_id) {
			$this->model_extension_shipping_productship->copyCost((int)$args[0], (int)$product_id);
		}
	}

	/**
	 * Event admin/model/catalog/product/deleteProduct/after
	 */
	public function deleted(&$route, &$args, &$output) {
		$this->load->model('extension/shipping/productship');

		$this->model_extension_shipping_productship->deleteCost((int)$args[0]);
	}

	private function events(): array {
		return array(
			array('productship_form', 'admin/view/catalog/product_form/after', 'form'),
			array('productship_add', 'admin/model/catalog/product/addProduct/after', 'added'),
			array('productship_edit', 'admin/model/catalog/product/editProduct/after', 'edited'),
			array('productship_copy_before', 'admin/model/catalog/product/copyProduct/before', 'beforeCopy'),
			array('productship_copy', 'admin/model/catalog/product/copyProduct/after', 'copied'),
			array('productship_delete', 'admin/model/catalog/product/deleteProduct/after', 'deleted')
		);
	}

	public function install(): void {
		$this->load->model('extension/shipping/productship');

		$this->model_extension_shipping_productship->install();

		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
			$this->model_setting_event->addEvent($event[0], $event[1], 'extension/shipping/productship/' . $event[2], 1, 0);
		}
	}

	/**
	 * The cost table stays, so a reinstall keeps the costs typed into every product.
	 */
	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
		}
	}
}

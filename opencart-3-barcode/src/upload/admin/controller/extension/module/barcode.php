<?php
/**
 * Barcode Labels and Scanner for OpenCart 3: print barcode label sheets for products and look up or count stock with a scanner.
 */
class ControllerExtensionModuleBarcode extends Controller {
	private $error = array();

	private $defaults = array(
		'module_barcode_status' => 0,
		'module_barcode_source' => 'EAN',
		'module_barcode_preset' => 'a4-24',
		'module_barcode_name'   => 1,
		'module_barcode_price'  => 'auto',
		'module_barcode_text'   => 1
	);

	// Label sheets: page size, columns, rows, label size, margins and gaps, all in mm.
	const PRESETS = array(
		'a4-24'       => array('page' => array(210, 297), 'cols' => 3, 'rows' => 8, 'w' => 70, 'h' => 37, 'top' => 0.5, 'left' => 0, 'gx' => 0, 'gy' => 0),
		'a4-40'       => array('page' => array(210, 297), 'cols' => 4, 'rows' => 10, 'w' => 52.5, 'h' => 29.7, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0),
		'a4-65'       => array('page' => array(210, 297), 'cols' => 5, 'rows' => 13, 'w' => 38.1, 'h' => 21.2, 'top' => 10.7, 'left' => 4.7, 'gx' => 2.5, 'gy' => 0),
		'letter-30'   => array('page' => array(215.9, 279.4), 'cols' => 3, 'rows' => 10, 'w' => 66.7, 'h' => 25.4, 'top' => 12.7, 'left' => 4.8, 'gx' => 3.2, 'gy' => 0),
		'roll-50x25'  => array('page' => array(50, 25), 'cols' => 1, 'rows' => 1, 'w' => 50, 'h' => 25, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0),
		'roll-57x32'  => array('page' => array(57, 32), 'cols' => 1, 'rows' => 1, 'w' => 57, 'h' => 32, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0)
	);

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_barcode');

		$data = array();

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	private function order(string $source): array {
		return array_values(array_unique(array_merge(array($source), array('EAN', 'UPC', 'SKU', 'MODEL'))));
	}

	private function page(string $template, array $data, string $title): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $title, 'href' => '')
		);

		$data['user_token'] = $this->session->data['user_token'];
		$data['link_settings'] = $this->url->link('extension/module/barcode', $token, true);
		$data['link_labels'] = $this->url->link('extension/module/barcode/labels', $token, true);
		$data['link_scan'] = $this->url->link('extension/module/barcode/scan', $token, true);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/' . $template, $data));
	}

	public function index(): void {
		$this->load->language('extension/module/barcode');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$this->model_setting_setting->editSetting('module_barcode', array(
				'module_barcode_status' => (int)!empty($post['module_barcode_status']),
				'module_barcode_source' => $post['module_barcode_source'],
				'module_barcode_preset' => $post['module_barcode_preset'],
				'module_barcode_name'   => (int)!empty($post['module_barcode_name']),
				'module_barcode_price'  => $post['module_barcode_price'],
				'module_barcode_text'   => (int)!empty($post['module_barcode_text'])
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data = $this->setting();

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['action'] = $this->url->link('extension/module/barcode', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['presets'] = array_keys(self::PRESETS);

		$this->page('barcode', $data, $this->language->get('heading_title'));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/barcode')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$source = isset($post['module_barcode_source']) ? (string)$post['module_barcode_source'] : '';
		$preset = isset($post['module_barcode_preset']) ? (string)$post['module_barcode_preset'] : '';
		$price = isset($post['module_barcode_price']) ? (string)$post['module_barcode_price'] : '';

		if (!in_array($source, array('EAN', 'UPC', 'SKU', 'MODEL')) || !isset(self::PRESETS[$preset]) || !in_array($price, array('auto', 'inc', 'ex', 'none'))) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	/**
	 * Print labels: choose products and quantities, the sheet and the first free label.
	 */
	public function labels(): void {
		$this->load->language('extension/module/barcode');

		$title = $this->language->get('heading_labels');

		$this->document->setTitle($title);

		$data = $this->setting();

		$data['presets'] = array_keys(self::PRESETS);

		// Products ticked in Catalog > Products arrive as product_ids=1,2,3.
		$this->load->model('extension/module/barcode');

		$data['items'] = array();

		$ids = array_filter(array_map('intval', explode(',', isset($this->request->get['product_ids']) ? (string)$this->request->get['product_ids'] : '')));

		foreach (array_slice($ids, 0, 200) as $product_id) {
			$product = $this->model_extension_module_barcode->getProduct($product_id);

			if ($product) {
				$data['items'][] = array('product_id' => $product_id, 'name' => html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8'), 'quantity' => 1);
			}
		}

		$this->page('barcode_labels', $data, $title);
	}

	/**
	 * The printable sheet. A plain page with no admin header, sized in mm for the chosen labels.
	 */
	public function sheet(): void {
		$this->load->language('extension/module/barcode');
		$this->load->model('extension/module/barcode');

		$setting = $this->setting();

		$preset_code = isset($this->request->get['preset']) ? (string)$this->request->get['preset'] : $setting['module_barcode_preset'];
		$preset = isset(self::PRESETS[$preset_code]) ? self::PRESETS[$preset_code] : self::PRESETS['a4-24'];

		$start = max(1, min($preset['cols'] * $preset['rows'], isset($this->request->get['start']) ? (int)$this->request->get['start'] : 1));

		$price_mode = $setting['module_barcode_price'];

		if ($price_mode == 'auto') {
			$price_mode = $this->config->get('config_tax') ? 'inc' : 'ex';
		}

		$labels = array();
		$errors = array();

		foreach ((array)(isset($this->request->get['item']) ? $this->request->get['item'] : array()) as $product_id => $quantity) {
			$product = $this->model_extension_module_barcode->getProduct((int)$product_id);
			$quantity = max(0, min(500, (int)array_sum(array_map('intval', (array)$quantity))));

			if (!$product || !$quantity) {
				continue;
			}

			$code = $this->model_extension_module_barcode->pickCode($this->model_extension_module_barcode->getCodes((int)$product_id), $this->order($setting['module_barcode_source']));
			$name = html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8');
			$svg = $code['value'] !== '' ? $this->model_extension_module_barcode->svg($code['value']) : '';

			if ($svg === '') {
				$errors[] = sprintf($this->language->get('error_encode'), $name, $code['value']);

				continue;
			}

			$price = '';

			if ($price_mode != 'none') {
				$price = $this->price($product, $price_mode);
			}

			for ($i = 0; $i < $quantity; $i++) {
				$labels[] = array(
					'name'  => $setting['module_barcode_name'] ? $name : '',
					'price' => $price,
					'code'  => $setting['module_barcode_text'] ? $code['value'] : '',
					'svg'   => $svg
				);
			}
		}

		$per_page = $preset['cols'] * $preset['rows'];

		// Empty places for labels already used on the first sheet.
		$cells = array_merge(array_fill(0, $start - 1, null), $labels);

		$data['pages'] = array_chunk($cells, $per_page);
		$data['preset'] = $preset;
		$data['errors'] = $errors;
		$data['count'] = count($labels);
		$data['title'] = $this->language->get('heading_labels');
		$data['text_print'] = $this->language->get('button_print');
		$data['text_sheet_help'] = $this->language->get('text_sheet_help');

		$this->response->setOutput($this->load->view('extension/module/barcode_sheet', $data));
	}

	/**
	 * The scanner page. A USB or Bluetooth scanner types the code and presses Enter, like a keyboard.
	 */
	public function scan(): void {
		$this->load->language('extension/module/barcode');

		$title = $this->language->get('heading_scan');

		$this->document->setTitle($title);

		$data = array();
		$data['lookup'] = $this->url->link('extension/module/barcode/lookup', 'user_token=' . $this->session->data['user_token'], true);
		$data['stock'] = $this->url->link('extension/module/barcode/stock', 'user_token=' . $this->session->data['user_token'], true);
		$data['can_modify'] = $this->user->hasPermission('modify', 'extension/module/barcode');

		$this->page('barcode_scan', $data, $title);
	}

	public function lookup(): void {
		$this->load->language('extension/module/barcode');
		$this->load->model('extension/module/barcode');
		$this->load->model('tool/image');

		$json = array();

		$code = trim(html_entity_decode(isset($this->request->get['code']) ? (string)$this->request->get['code'] : '', ENT_QUOTES, 'UTF-8'));

		if (!$this->user->hasPermission('access', 'extension/module/barcode')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($code === '') {
			$json['error'] = $this->language->get('error_code');
		} else {
			$json['products'] = array();

			foreach ($this->model_extension_module_barcode->findByCode($code) as $product_id) {
				$json['products'][] = $this->product((int)$product_id);
			}

			if (!$json['products']) {
				$json['error'] = sprintf($this->language->get('error_not_found'), htmlspecialchars($code));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Change the stock of one product: delta=+1 / -1 for receiving and picking, or quantity=N for a count.
	 */
	public function stock(): void {
		$this->load->language('extension/module/barcode');
		$this->load->model('extension/module/barcode');
		$this->load->model('tool/image');

		$json = array();

		$product_id = isset($this->request->post['product_id']) ? (int)$this->request->post['product_id'] : 0;

		if (!$this->user->hasPermission('modify', 'extension/module/barcode')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->model_extension_module_barcode->getProduct($product_id)) {
			$json['error'] = $this->language->get('error_product');
		} elseif (isset($this->request->post['quantity']) && $this->request->post['quantity'] !== '') {
			if (!preg_match('/^-?\d{1,7}$/', (string)$this->request->post['quantity'])) {
				$json['error'] = $this->language->get('error_quantity');
			} else {
				$this->model_extension_module_barcode->setQuantity($product_id, (int)$this->request->post['quantity']);
			}
		} else {
			$delta = isset($this->request->post['delta']) ? (int)$this->request->post['delta'] : 0;

			if ($delta < -1000 || $delta > 1000 || !$delta) {
				$json['error'] = $this->language->get('error_quantity');
			} else {
				$this->model_extension_module_barcode->addQuantity($product_id, $delta);
			}
		}

		if (!$json) {
			$json['product'] = $this->product($product_id);
			$json['success'] = $this->language->get('text_stock');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The shelf price a guest sees in the store: special or discount first, with tax ('inc') or without ('ex').
	 * OpenCart 3 sets up $this->tax in the admin with the store address, the same rates a guest gets.
	 */
	private function price(array $product, string $mode): string {
		$price = $this->model_extension_module_barcode->getShelfPrice((int)$product['product_id']);

		if ($mode == 'inc') {
			$price = $this->tax->calculate($price, (int)$product['tax_class_id'], true);
		}

		return $this->currency->format($price, $this->config->get('config_currency'));
	}

	private function product(int $product_id): array {
		$product = $this->model_extension_module_barcode->getProduct($product_id);
		$codes = $this->model_extension_module_barcode->getCodes($product_id);
		$image = html_entity_decode((string)$product['image'], ENT_QUOTES, 'UTF-8');

		return array(
			'product_id' => $product_id,
			'name'       => htmlspecialchars(html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8')),
			'model'      => htmlspecialchars(html_entity_decode((string)$product['model'], ENT_QUOTES, 'UTF-8')),
			'codes'      => array_map('htmlspecialchars', $codes),
			'quantity'   => (int)$product['quantity'],
			'subtract'   => (int)$product['subtract'],
			'status'     => (int)$product['status'],
			'price'      => $this->price($product, $this->config->get('config_tax') ? 'inc' : 'ex'),
			'thumb'      => $this->model_tool_image->resize(is_file(DIR_IMAGE . $image) ? $image : 'no_image.png', 80, 80),
			'edit'       => str_replace('&amp;', '&', $this->url->link('catalog/product/edit', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $product_id, true))
		);
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('barcode_menu');
		$this->model_setting_event->deleteEventByCode('barcode_product');

		$this->model_setting_event->addEvent('barcode_menu', 'admin/view/common/column_left/before', 'extension/event/barcode/menu');
		$this->model_setting_event->addEvent('barcode_product', 'admin/view/catalog/product_list/after', 'extension/event/barcode/productList');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('barcode_menu');
		$this->model_setting_event->deleteEventByCode('barcode_product');
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\Barcode\Module;
/**
 * Barcode Labels and Scanner: print barcode label sheets for products and look up or count stock with a scanner.
 */
class Barcode extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/barcode/module/barcode';

	private array $defaults = [
		'module_barcode_status' => 0,
		'module_barcode_source' => 'EAN',
		'module_barcode_preset' => 'a4-24',
		'module_barcode_name'   => 1,
		'module_barcode_price'  => 'auto',
		'module_barcode_text'   => 1
	];

	// Label sheets: page size, columns, rows, label size, margins and gaps, all in mm.
	public const PRESETS = [
		'a4-24'       => ['page' => [210, 297], 'cols' => 3, 'rows' => 8, 'w' => 70, 'h' => 37, 'top' => 0.5, 'left' => 0, 'gx' => 0, 'gy' => 0],
		'a4-40'       => ['page' => [210, 297], 'cols' => 4, 'rows' => 10, 'w' => 52.5, 'h' => 29.7, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0],
		'a4-65'       => ['page' => [210, 297], 'cols' => 5, 'rows' => 13, 'w' => 38.1, 'h' => 21.2, 'top' => 10.7, 'left' => 4.7, 'gx' => 2.5, 'gy' => 0],
		'letter-30'   => ['page' => [215.9, 279.4], 'cols' => 3, 'rows' => 10, 'w' => 66.7, 'h' => 25.4, 'top' => 12.7, 'left' => 4.8, 'gx' => 3.2, 'gy' => 0],
		'roll-50x25'  => ['page' => [50, 25], 'cols' => 1, 'rows' => 1, 'w' => 50, 'h' => 25, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0],
		'roll-57x32'  => ['page' => [57, 32], 'cols' => 1, 'rows' => 1, 'w' => 57, 'h' => 32, 'top' => 0, 'left' => 0, 'gx' => 0, 'gy' => 0]
	];

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_barcode');

		$data = [];

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	private function order(string $source): array {
		return array_values(array_unique(array_merge([$source], ['EAN', 'UPC', 'SKU', 'MODEL'])));
	}

	private function page(string $template, array $data, string $title): void {
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $title, 'href' => '']
		];

		$data['user_token'] = $this->session->data['user_token'];
		$data['link_settings'] = $this->url->link($this->route, $token);
		$data['link_labels'] = $this->url->link($this->route . '.labels', $token);
		$data['link_scan'] = $this->url->link($this->route . '.scan', $token);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/barcode/module/' . $template, $data));
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$data = $this->setting();

		$data['save'] = $this->url->link($this->route . '.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');
		$data['presets'] = array_keys(self::PRESETS);

		$this->page('barcode', $data, $this->language->get('heading_title'));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$source = (string)($post['module_barcode_source'] ?? '');
		$preset = (string)($post['module_barcode_preset'] ?? '');
		$price = (string)($post['module_barcode_price'] ?? '');

		if (!in_array($source, ['EAN', 'UPC', 'SKU', 'MODEL']) || !isset(self::PRESETS[$preset]) || !in_array($price, ['auto', 'inc', 'ex', 'none'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_barcode', [
				'module_barcode_status' => (int)!empty($post['module_barcode_status']),
				'module_barcode_source' => $source,
				'module_barcode_preset' => $preset,
				'module_barcode_name'   => (int)!empty($post['module_barcode_name']),
				'module_barcode_price'  => $price,
				'module_barcode_text'   => (int)!empty($post['module_barcode_text'])
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Print labels: choose products and quantities, the sheet and the first free label.
	 */
	public function labels(): void {
		$this->load->language($this->route);

		$title = $this->language->get('heading_labels');

		$this->document->setTitle($title);

		$data = $this->setting();

		$data['presets'] = array_keys(self::PRESETS);
		$data['sheet'] = $this->url->link($this->route . '.sheet', 'user_token=' . $this->session->data['user_token']);

		// Products ticked in Catalog > Products arrive as product_ids=1,2,3.
		$this->load->model('extension/barcode/module/barcode');

		$data['items'] = [];

		$ids = array_filter(array_map('intval', explode(',', (string)($this->request->get['product_ids'] ?? ''))));

		foreach (array_slice($ids, 0, 200) as $product_id) {
			$product = $this->model_extension_barcode_module_barcode->getProduct($product_id);

			if ($product) {
				$data['items'][] = ['product_id' => $product_id, 'name' => html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8'), 'quantity' => 1];
			}
		}

		$this->page('barcode_labels', $data, $title);
	}

	/**
	 * The printable sheet. A plain page with no admin header, sized in mm for the chosen labels.
	 */
	public function sheet(): void {
		$this->load->language($this->route);
		$this->load->model('extension/barcode/module/barcode');

		$setting = $this->setting();

		$preset_code = (string)($this->request->get['preset'] ?? $setting['module_barcode_preset']);
		$preset = self::PRESETS[$preset_code] ?? self::PRESETS['a4-24'];

		$start = max(1, min($preset['cols'] * $preset['rows'], (int)($this->request->get['start'] ?? 1)));

		$price_mode = $setting['module_barcode_price'];

		if ($price_mode == 'auto') {
			$price_mode = $this->config->get('config_tax') ? 'inc' : 'ex';
		}

		$labels = [];
		$errors = [];

		foreach ((array)($this->request->get['item'] ?? []) as $product_id => $quantity) {
			$product = $this->model_extension_barcode_module_barcode->getProduct((int)$product_id);
			$quantity = max(0, min(500, (int)array_sum(array_map('intval', (array)$quantity))));

			if (!$product || !$quantity) {
				continue;
			}

			$code = $this->model_extension_barcode_module_barcode->pickCode($this->model_extension_barcode_module_barcode->getCodes((int)$product_id), $this->order($setting['module_barcode_source']));
			$name = html_entity_decode($product['name'], ENT_QUOTES, 'UTF-8');
			$svg = $code['value'] !== '' ? $this->model_extension_barcode_module_barcode->svg($code['value']) : '';

			if ($svg === '') {
				$errors[] = sprintf($this->language->get('error_encode'), $name, $code['value']);

				continue;
			}

			$price = '';

			if ($price_mode != 'none') {
				$price = $this->price($product, $price_mode);
			}

			for ($i = 0; $i < $quantity; $i++) {
				$labels[] = [
					'name'  => $setting['module_barcode_name'] ? $name : '',
					'price' => $price,
					'code'  => $setting['module_barcode_text'] ? $code['value'] : '',
					'svg'   => $svg
				];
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

		$this->response->setOutput($this->load->view('extension/barcode/module/barcode_sheet', $data));
	}

	/**
	 * The scanner page. A USB or Bluetooth scanner types the code and presses Enter, like a keyboard.
	 */
	public function scan(): void {
		$this->load->language($this->route);

		$title = $this->language->get('heading_scan');

		$this->document->setTitle($title);

		$data = [];
		$data['lookup'] = $this->url->link($this->route . '.lookup', 'user_token=' . $this->session->data['user_token']);
		$data['stock'] = $this->url->link($this->route . '.stock', 'user_token=' . $this->session->data['user_token']);
		$data['can_modify'] = $this->user->hasPermission('modify', $this->route);

		$this->page('barcode_scan', $data, $title);
	}

	public function lookup(): void {
		$this->load->language($this->route);
		$this->load->model('extension/barcode/module/barcode');
		$this->load->model('tool/image');

		$json = [];

		$code = trim(html_entity_decode((string)($this->request->get['code'] ?? ''), ENT_QUOTES, 'UTF-8'));

		if (!$this->user->hasPermission('access', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($code === '') {
			$json['error'] = $this->language->get('error_code');
		} else {
			$json['products'] = [];

			foreach ($this->model_extension_barcode_module_barcode->findByCode($code) as $product_id) {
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
		$this->load->language($this->route);
		$this->load->model('extension/barcode/module/barcode');
		$this->load->model('tool/image');

		$json = [];

		$product_id = (int)($this->request->post['product_id'] ?? 0);

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->model_extension_barcode_module_barcode->getProduct($product_id)) {
			$json['error'] = $this->language->get('error_product');
		} elseif (isset($this->request->post['quantity']) && $this->request->post['quantity'] !== '') {
			if (!preg_match('/^-?\d{1,7}$/', (string)$this->request->post['quantity'])) {
				$json['error'] = $this->language->get('error_quantity');
			} else {
				$this->model_extension_barcode_module_barcode->setQuantity($product_id, (int)$this->request->post['quantity']);
			}
		} else {
			$delta = (int)($this->request->post['delta'] ?? 0);

			if ($delta < -1000 || $delta > 1000 || !$delta) {
				$json['error'] = $this->language->get('error_quantity');
			} else {
				$this->model_extension_barcode_module_barcode->addQuantity($product_id, $delta);
			}
		}

		if (!$json) {
			$json['product'] = $this->product($product_id);
			$json['success'] = $this->language->get('text_stock');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private ?object $tax = null;

	/**
	 * The shelf price a guest sees in the store: special or discount first, with tax ('inc') or without ('ex').
	 */
	private function price(array $product, string $mode): string {
		$price = $this->model_extension_barcode_module_barcode->getShelfPrice((int)$product['product_id']);

		if ($mode == 'inc') {
			// Tax the way the store front does for a guest: rates for the store address, plus the shipping or
			// payment rates of the store's own address when "Use Store Tax Address" is set to that.
			if (!$this->tax) {
				$this->tax = new \Opencart\System\Library\Cart\Tax($this->registry);

				$country_id = (int)$this->config->get('config_country_id');
				$zone_id = (int)$this->config->get('config_zone_id');

				if ($this->config->get('config_tax_default') == 'shipping') {
					$this->tax->setShippingAddress($country_id, $zone_id);
				} elseif ($this->config->get('config_tax_default') == 'payment') {
					$this->tax->setPaymentAddress($country_id, $zone_id);
				}

				$this->tax->setStoreAddress($country_id, $zone_id);
			}

			$price = $this->tax->calculate($price, (int)$product['tax_class_id'], true);
		}

		return $this->currency->format($price, $this->config->get('config_currency'));
	}

	private function product(int $product_id): array {
		$product = $this->model_extension_barcode_module_barcode->getProduct($product_id);
		$codes = $this->model_extension_barcode_module_barcode->getCodes($product_id);

		return [
			'product_id' => $product_id,
			'name'       => htmlspecialchars(html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8')),
			'model'      => htmlspecialchars((string)$product['model']),
			'codes'      => array_map('htmlspecialchars', $codes),
			'quantity'   => (int)$product['quantity'],
			'subtract'   => (int)$product['subtract'],
			'status'     => (int)$product['status'],
			'price'      => $this->price($product, $this->config->get('config_tax') ? 'inc' : 'ex'),
			'thumb'      => $this->model_tool_image->resize(is_file(DIR_IMAGE . html_entity_decode((string)$product['image'], ENT_QUOTES, 'UTF-8')) ? html_entity_decode((string)$product['image'], ENT_QUOTES, 'UTF-8') : 'no_image.png', 80, 80),
			'edit'       => str_replace('&amp;', '&', $this->url->link('catalog/product.form', 'user_token=' . $this->session->data['user_token'] . '&product_id=' . $product_id))
		];
	}

	/**
	 * admin/view/common/column_left/before: add Print Barcode Labels and Barcode Scanner under Catalog.
	 */
	public function menu(string &$route, array &$args): void {
		if (!$this->config->get('module_barcode_status') || !$this->user->hasPermission('access', $this->route) || empty($args['menus'])) {
			return;
		}

		$this->load->language($this->route, 'barcode');

		$token = 'user_token=' . $this->session->data['user_token'];

		foreach ($args['menus'] as &$menu) {
			if (($menu['id'] ?? '') == 'menu-catalog') {
				$menu['children'][] = ['name' => $this->language->get('barcode_menu_labels'), 'href' => $this->url->link($this->route . '.labels', $token), 'children' => []];
				$menu['children'][] = ['name' => $this->language->get('barcode_menu_scan'), 'href' => $this->url->link($this->route . '.scan', $token), 'children' => []];
			}
		}
	}

	/**
	 * admin/view/catalog/product/after: a Print labels button that takes the ticked products.
	 */
	public function productList(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_barcode_status') || !$this->user->hasPermission('access', $this->route)) {
			return;
		}

		$this->load->language($this->route, 'barcode');

		$url = $this->url->link($this->route . '.labels', 'user_token=' . $this->session->data['user_token']);
		$label = $this->language->get('barcode_button_labels');
		$empty = $this->language->get('barcode_text_select');

		$button = '<button type="button" id="button-barcode-labels" data-bs-toggle="tooltip" title="' . htmlspecialchars($label) . '" class="btn btn-light"><i class="fa-solid fa-barcode"></i></button> ';
		$script = '<script>$(document).on("click", "#button-barcode-labels", function () { var ids = $("#form-product input[name^=\'selected\']:checked").map(function () { return this.value; }).get(); if (!ids.length) { alert(' . json_encode($empty) . '); return; } location = ' . json_encode(str_replace('&amp;', '&', $url)) . ' + "&product_ids=" + ids.join(","); });</script>';

		// The buttons at the top right of Catalog > Products: put ours first.
		$pos = strpos($output, '<div class="float-end">');

		if ($pos !== false) {
			$output = substr_replace($output, $button, $pos + strlen('<div class="float-end">'), 0);
			$output = str_replace('</body>', $script . '</body>', $output);
		}
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('barcode_menu');
		$this->model_setting_event->deleteEventByCode('barcode_product');

		$this->model_setting_event->addEvent(['code' => 'barcode_menu', 'description' => 'Barcode Labels and Scanner: Catalog menu links', 'trigger' => 'admin/view/common/column_left/before', 'action' => $this->route . '.menu', 'status' => 1, 'sort_order' => 0]);
		$this->model_setting_event->addEvent(['code' => 'barcode_product', 'description' => 'Barcode Labels and Scanner: Print labels button on Catalog > Products', 'trigger' => 'admin/view/catalog/product/after', 'action' => $this->route . '.productList', 'status' => 1, 'sort_order' => 0]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('barcode_menu');
		$this->model_setting_event->deleteEventByCode('barcode_product');
	}
}

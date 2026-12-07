<?php
/**
 * Quick Order Form for OpenCart 3: type or paste product codes and quantities, then add them all to the cart.
 */
class ControllerExtensionModuleQuickorder extends Controller {
	/**
	 * '' when the customer may use the page, otherwise why not: 'status', 'login' or 'group'.
	 */
	private function denied(): string {
		if (!$this->config->get('module_quickorder_status')) {
			return 'status';
		}

		if ($this->config->get('module_quickorder_login') && !$this->customer->isLogged()) {
			return 'login';
		}

		$groups = (array)$this->config->get('module_quickorder_groups');

		if ($groups && !in_array((int)$this->config->get('config_customer_group_id'), array_map('intval', $groups))) {
			return 'group';
		}

		return '';
	}

	private function fields(): array {
		$fields = (array)$this->config->get('module_quickorder_fields');

		return $fields ? $fields : array('MODEL', 'SKU');
	}

	public function index(): void {
		$this->load->language('extension/module/quickorder');

		$denied = $this->denied();

		if ($denied == 'login') {
			$this->session->data['redirect'] = $this->url->link('extension/module/quickorder', '', true);

			$this->response->redirect($this->url->link('account/login', '', true));
		}

		if ($denied == 'status') {
			$this->response->redirect($this->url->link('error/not_found'));
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home')),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/quickorder'))
		);

		$data['denied'] = $denied == 'group' ? $this->language->get('error_group') : '';

		$rows = (int)$this->config->get('module_quickorder_rows');

		$data['rows'] = max(1, min(50, $rows ? $rows : 5));
		$data['lookup'] = $this->url->link('extension/module/quickorder/lookup');
		$data['add'] = $this->url->link('extension/module/quickorder/add');
		$data['cart'] = $this->url->link('checkout/cart');
		$data['checkout'] = $this->url->link('checkout/checkout', '', true);

		$names = array();

		foreach ($this->fields() as $field) {
			$names[] = $this->language->get('text_field_' . $field);
		}

		$data['text_intro'] = sprintf($this->language->get('text_intro'), implode(', ', $names));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view('extension/module/quickorder', $data));
	}

	/**
	 * Find one product by its code. Returns array('product' => product info) or array('error' => message).
	 */
	private function find(string $code): array {
		$this->load->model('extension/module/quickorder');
		$this->load->model('catalog/product');

		$products = array();

		foreach ($this->model_extension_module_quickorder->findByCode($code, $this->fields()) as $product_id) {
			// getProduct() applies the store front rules: store, status, date available, customer group prices.
			$product_info = $this->model_catalog_product->getProduct((int)$product_id);

			if ($product_info) {
				$products[] = $product_info;
			}
		}

		if (!$products) {
			return array('error' => sprintf($this->language->get('error_not_found'), htmlspecialchars($code)));
		}

		if (count($products) > 1) {
			return array('error' => sprintf($this->language->get('error_many'), htmlspecialchars($code)));
		}

		return array('product' => $products[0]);
	}

	/**
	 * True when the product page would ask for something first: a required option or a subscription profile.
	 */
	private function needsChoice(int $product_id): bool {
		foreach ($this->model_catalog_product->getProductOptions($product_id) as $product_option) {
			if ($product_option['required']) {
				return true;
			}
		}

		return (bool)$this->model_catalog_product->getProfiles($product_id);
	}

	private function info(array $product_info): array {
		$this->load->model('tool/image');

		$price = '';

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$value = (float)$product_info['special'] ? $product_info['special'] : $product_info['price'];

			$price = $this->currency->format($this->tax->calculate($value, $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		}

		// Stock text as on the product page.
		if ($product_info['quantity'] <= 0) {
			$stock = $product_info['stock_status'];
		} elseif ($this->config->get('config_stock_display')) {
			$stock = sprintf($this->language->get('text_in_stock'), (int)$product_info['quantity']);
		} else {
			$stock = $this->language->get('text_instock');
		}

		$image = html_entity_decode((string)$product_info['image'], ENT_QUOTES, 'UTF-8');

		return array(
			'product_id' => (int)$product_info['product_id'],
			'name'       => $product_info['name'],
			'model'      => $product_info['model'],
			'price'      => $price,
			'stock'      => $stock,
			'minimum'    => max(1, (int)$product_info['minimum']),
			'thumb'      => $this->model_tool_image->resize(is_file(DIR_IMAGE . $image) ? $image : 'placeholder.png', 48, 48),
			'href'       => str_replace('&amp;', '&', $this->url->link('product/product', 'product_id=' . $product_info['product_id']))
		);
	}

	/**
	 * GET code=...: the product a code belongs to, for the row preview.
	 */
	public function lookup(): void {
		$this->load->language('extension/module/quickorder');

		$json = array();

		$code = trim(html_entity_decode(isset($this->request->get['code']) ? (string)$this->request->get['code'] : '', ENT_QUOTES, 'UTF-8'));

		if ($this->denied()) {
			$json['error'] = $this->language->get('error_denied');
		} elseif ($code === '') {
			$json['error'] = $this->language->get('error_code');
		} else {
			$found = $this->find($code);

			if (isset($found['error'])) {
				$json['error'] = $found['error'];
			} else {
				$json['product'] = $this->info($found['product']);

				if ($this->needsChoice((int)$found['product']['product_id'])) {
					$json['product']['options'] = sprintf($this->language->get('error_options'), $json['product']['href']);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * POST rows[n][code], rows[n][quantity]: add every row it can, and say what happened to each one.
	 */
	public function add(): void {
		$this->load->language('extension/module/quickorder');

		$json = array();

		if ($this->denied()) {
			$json['error'] = $this->language->get('error_denied');
		} else {
			$json['rows'] = array();

			$added = 0;

			foreach (array_slice(isset($this->request->post['rows']) ? (array)$this->request->post['rows'] : array(), 0, 100, true) as $key => $row) {
				$code = trim(html_entity_decode(isset($row['code']) ? (string)$row['code'] : '', ENT_QUOTES, 'UTF-8'));
				$quantity = isset($row['quantity']) ? (int)$row['quantity'] : 0;

				if ($code === '') {
					continue;
				}

				$result = array('key' => $key, 'code' => htmlspecialchars($code));

				$found = $this->find($code);

				if (isset($found['error'])) {
					$result['error'] = $found['error'];
				} elseif ($quantity < 1 || $quantity > 10000) {
					$result['error'] = $this->language->get('error_quantity');
				} else {
					$product_info = $found['product'];
					$info = $this->info($product_info);

					$result['product'] = $info;

					// Quantity already in the cart counts towards the minimum and the stock, as at checkout.
					$in_cart = 0;

					foreach ($this->cart->getProducts() as $product) {
						if ($product['product_id'] == $product_info['product_id']) {
							$in_cart += $product['quantity'];
						}
					}

					if ($this->needsChoice((int)$product_info['product_id'])) {
						$result['error'] = sprintf($this->language->get('error_options'), $info['href']);
					} elseif ($quantity + $in_cart < $info['minimum']) {
						$result['error'] = sprintf($this->language->get('error_minimum'), $info['minimum']);
					} elseif (!$this->config->get('config_stock_checkout') && $product_info['subtract'] && $quantity + $in_cart > (int)$product_info['quantity']) {
						$result['error'] = (int)$product_info['quantity'] > 0 ? sprintf($this->language->get('error_stock'), (int)$product_info['quantity']) : $this->language->get('error_out');
					} else {
						$this->cart->add((int)$product_info['product_id'], $quantity);

						$result['success'] = sprintf($this->language->get('text_added'), $quantity);

						$added++;
					}
				}

				$json['rows'][] = $result;
			}

			if ($added) {
				// As checkout/cart/add does: the cart changed, so shipping and payment must be chosen again.
				unset($this->session->data['shipping_method']);
				unset($this->session->data['shipping_methods']);
				unset($this->session->data['payment_method']);
				unset($this->session->data['payment_methods']);

				$json['success'] = sprintf($this->language->get('text_success'), $added);
			} elseif (!$json['rows']) {
				$json['error'] = $this->language->get('error_empty');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * catalog/view/account/account/after: a Quick order link above Order history.
	 */
	public function account(&$route, &$args, &$output): void {
		if (!$this->config->get('module_quickorder_account') || $this->denied() || empty($args['order'])) {
			return;
		}

		$pos = strpos($output, '<a href="' . $args['order'] . '"');
		$li = $pos !== false ? strrpos(substr($output, 0, $pos), '<li') : false;

		if ($li !== false) {
			// Read the title from the file: loading it would replace the account page's own heading_title.
			$_ = array();

			require(DIR_LANGUAGE . 'en-gb/extension/module/quickorder.php');

			$file = DIR_LANGUAGE . basename((string)$this->config->get('config_language')) . '/extension/module/quickorder.php';

			if (is_file($file)) {
				require($file);
			}

			$output = substr_replace($output, '<li><a href="' . $this->url->link('extension/module/quickorder') . '">' . $_['heading_title'] . '</a></li>', $li, 0);
		}
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Quickorder\Module;
/**
 * Quick Order Form: type or paste product codes and quantities, then add them all to the cart.
 */
class Quickorder extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/quickorder/module/quickorder';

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

		return $fields ?: ['MODEL', 'SKU'];
	}

	public function index(): void {
		$this->load->language($this->route);

		$denied = $this->denied();

		if ($denied == 'login') {
			$this->session->data['redirect'] = $this->url->link($this->route, 'language=' . $this->config->get('config_language'));

			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language')));
		}

		if ($denied == 'status') {
			$this->response->redirect($this->url->link('error/not_found', 'language=' . $this->config->get('config_language')));
		}

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, 'language=' . $this->config->get('config_language'))]
		];

		$data['denied'] = $denied == 'group' ? $this->language->get('error_group') : '';

		$data['rows'] = max(1, min(50, (int)$this->config->get('module_quickorder_rows') ?: 5));
		$data['language'] = $this->config->get('config_language');
		$data['lookup'] = $this->url->link($this->route . '.lookup', 'language=' . $this->config->get('config_language'));
		$data['add'] = $this->url->link($this->route . '.add', 'language=' . $this->config->get('config_language'));
		$data['cart'] = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'));
		$data['checkout'] = $this->url->link('checkout/checkout', 'language=' . $this->config->get('config_language'));

		$names = [];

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

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * Find one product by its code and check it can go straight into the cart.
	 *
	 * Returns ['product' => product info] or ['error' => message].
	 */
	private function find(string $code): array {
		$this->load->model('extension/quickorder/module/quickorder');
		$this->load->model('catalog/product');

		$products = [];

		foreach ($this->model_extension_quickorder_module_quickorder->findByCode($code, $this->fields()) as $product_id) {
			// getProduct() applies the store front rules: store, status, date available, customer group prices.
			$product_info = $this->model_catalog_product->getProduct((int)$product_id);

			if ($product_info) {
				$products[] = $product_info;
			}
		}

		if (!$products) {
			return ['error' => sprintf($this->language->get('error_not_found'), htmlspecialchars($code))];
		}

		if (count($products) > 1) {
			return ['error' => sprintf($this->language->get('error_many'), htmlspecialchars($code))];
		}

		return ['product' => $products[0]];
	}

	/**
	 * The options the product page would ask for. A variant brings the values of its own variant options.
	 */
	private function options(array $product_info): array {
		$option = [];

		$override = $product_info['override']['variant'] ?? [];

		foreach ((array)$product_info['variant'] as $key => $value) {
			if (array_key_exists($key, $override)) {
				$option[$key] = $value;
			}
		}

		foreach ($this->model_catalog_product->getOptions($product_info['master_id'] ?: $product_info['product_id']) as $product_option) {
			if ($product_option['required'] && empty($option[$product_option['product_option_id']])) {
				return ['missing' => true];
			}
		}

		if ($this->model_catalog_product->getSubscriptions($product_info['product_id'])) {
			return ['missing' => true];
		}

		return ['option' => $option];
	}

	private function info(array $product_info): array {
		$this->load->model('tool/image');

		$price = '';

		if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
			$value = (float)$product_info['special'] ? $product_info['special'] : $product_info['price'];

			$price = $this->currency->format($this->tax->calculate($value, $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
		}

		// Stock text as on the product page: the out-of-stock status, the store's in-stock status, or the quantity.
		if ($product_info['quantity'] <= 0) {
			$stock_status_id = (int)$product_info['stock_status_id'];
		} elseif (!$this->config->get('config_stock_display')) {
			$stock_status_id = (int)$this->config->get('config_stock_status_id');
		} else {
			$stock_status_id = 0;
		}

		$this->load->model('localisation/stock_status');

		$stock_status_info = $stock_status_id ? $this->model_localisation_stock_status->getStockStatus($stock_status_id) : [];

		$stock = $stock_status_info ? $stock_status_info['name'] : sprintf($this->language->get('text_in_stock'), (int)$product_info['quantity']);

		$image = html_entity_decode((string)$product_info['image'], ENT_QUOTES, 'UTF-8');

		return [
			'product_id' => (int)$product_info['product_id'],
			'name'       => $product_info['name'],
			'model'      => $product_info['model'],
			'price'      => $price,
			'stock'      => $stock,
			'minimum'    => max(1, (int)$product_info['minimum']),
			'thumb'      => $this->model_tool_image->resize(is_file(DIR_IMAGE . $image) ? $image : 'placeholder.png', 48, 48),
			'href'       => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_info['product_id'])
		];
	}

	/**
	 * GET code=...: the product a code belongs to, for the row preview.
	 */
	public function lookup(): void {
		$this->load->language($this->route);

		$json = [];

		$code = trim(html_entity_decode((string)($this->request->get['code'] ?? ''), ENT_QUOTES, 'UTF-8'));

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

				if (isset($this->options($found['product'])['missing'])) {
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
		$this->load->language($this->route);

		$json = [];

		if ($this->denied()) {
			$json['error'] = $this->language->get('error_denied');
		} else {
			$json['rows'] = [];

			$added = 0;

			foreach (array_slice((array)($this->request->post['rows'] ?? []), 0, 100, true) as $key => $row) {
				$code = trim(html_entity_decode((string)($row['code'] ?? ''), ENT_QUOTES, 'UTF-8'));
				$quantity = (int)($row['quantity'] ?? 0);

				if ($code === '') {
					continue;
				}

				$result = ['key' => $key, 'code' => htmlspecialchars($code)];

				$found = $this->find($code);

				if (isset($found['error'])) {
					$result['error'] = $found['error'];
				} elseif ($quantity < 1 || $quantity > 10000) {
					$result['error'] = $this->language->get('error_quantity');
				} else {
					$product_info = $found['product'];
					$info = $this->info($product_info);
					$options = $this->options($product_info);

					$result['product'] = $info;

					// Quantity already in the cart counts towards the minimum and the stock, as at checkout.
					$in_cart = 0;

					foreach ($this->cart->getProducts() as $product) {
						if ($product['product_id'] == $product_info['product_id']) {
							$in_cart += $product['quantity'];
						}
					}

					if (isset($options['missing'])) {
						$result['error'] = sprintf($this->language->get('error_options'), $info['href']);
					} elseif ($quantity + $in_cart < $info['minimum']) {
						$result['error'] = sprintf($this->language->get('error_minimum'), $info['minimum']);
					} elseif (!$this->config->get('config_stock_checkout') && $product_info['subtract'] && $quantity + $in_cart > (int)$product_info['quantity']) {
						$result['error'] = (int)$product_info['quantity'] > 0 ? sprintf($this->language->get('error_stock'), (int)$product_info['quantity']) : $this->language->get('error_out');
					} else {
						$this->cart->add((int)$product_info['product_id'], $quantity, $options['option']);

						$result['success'] = sprintf($this->language->get('text_added'), $quantity);

						$added++;
					}
				}

				$json['rows'][] = $result;
			}

			if ($added) {
				// As checkout/cart.add does: the cart changed, so shipping and payment must be chosen again.
				unset($this->session->data['order_id']);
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
	public function account(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_quickorder_account') || $this->denied() || empty($args['order'])) {
			return;
		}

		$this->load->language($this->route, 'quickorder');

		$pos = strpos($output, '<a href="' . $args['order'] . '"');
		$li = $pos !== false ? strrpos(substr($output, 0, $pos), '<li') : false;

		if ($li !== false) {
			$output = substr_replace($output, '<li><a href="' . $this->url->link($this->route, 'language=' . $this->config->get('config_language')) . '">' . $this->language->get('quickorder_heading_title') . '</a></li>', $li, 0);
		}
	}
}

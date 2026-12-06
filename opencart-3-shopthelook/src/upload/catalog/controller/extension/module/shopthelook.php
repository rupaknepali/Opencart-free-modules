<?php
/**
 * Shop the Look for OpenCart 3.0.x: renders the image with its product hotspots.
 */
class ControllerExtensionModuleShopthelook extends Controller {
	public function index($setting = array()) {
		if (empty($setting['status']) || empty($setting['image']) || empty($setting['hotspot'])) {
			return '';
		}

		$file = html_entity_decode($setting['image'], ENT_QUOTES, 'UTF-8');

		if (!is_file(DIR_IMAGE . $file)) {
			return '';
		}

		$this->load->language('extension/module/shopthelook');

		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		// Keep the original ratio, so hotspot percentages land on the same spot at any size.
		list($original_width, $original_height) = getimagesize(DIR_IMAGE . $file);

		$width = min(max(200, isset($setting['width']) ? (int)$setting['width'] : 1200), $original_width);
		$height = (int)round($width * $original_height / max(1, $original_width));

		static $instance = 0;

		$data['id'] = 'stl-' . ++$instance;
		$data['title'] = isset($setting['title']) ? $setting['title'] : '';
		$data['name'] = isset($setting['name']) ? $setting['name'] : '';
		$data['image'] = $this->model_tool_image->resize($file, $width, $height);
		$data['width'] = $width;
		$data['height'] = $height;

		$data['hotspots'] = array();

		foreach ((array)$setting['hotspot'] as $hotspot) {
			// getProduct() only returns enabled products that belong to this store.
			$product_info = $this->model_catalog_product->getProduct((int)$hotspot['product_id']);

			if (!$product_info) {
				continue;
			}

			$image = $product_info['image'] && is_file(DIR_IMAGE . html_entity_decode($product_info['image'], ENT_QUOTES, 'UTF-8')) ? $product_info['image'] : 'placeholder.png';

			if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
				$price = $this->currency->format($this->tax->calculate($product_info['price'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
			} else {
				$price = false;
			}

			if ($price !== false && (float)$product_info['special']) {
				$special = $this->currency->format($this->tax->calculate($product_info['special'], $product_info['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);
			} else {
				$special = false;
			}

			// Products with required options can't go straight into the cart: send shoppers to the product page.
			$has_options = false;

			foreach ($this->model_catalog_product->getProductOptions($product_info['product_id']) as $option) {
				if ($option['required']) {
					$has_options = true;

					break;
				}
			}

			$data['hotspots'][] = array(
				'x'           => (float)$hotspot['x'],
				'y'           => (float)$hotspot['y'],
				'product_id'  => $product_info['product_id'],
				'name'        => $product_info['name'],
				'thumb'       => $this->model_tool_image->resize(html_entity_decode($image, ENT_QUOTES, 'UTF-8'), 120, 120),
				'price'       => $price,
				'special'     => $special,
				'minimum'     => max(1, (int)$product_info['minimum']),
				'has_options' => $has_options,
				'href'        => $this->url->link('product/product', 'product_id=' . $product_info['product_id'])
			);
		}

		if (!$data['hotspots']) {
			return '';
		}

		return $this->load->view('extension/module/shopthelook', $data);
	}
}

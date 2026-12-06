<?php
namespace Opencart\Catalog\Controller\Extension\Shopthelook\Module;
/**
 * Shop the Look: renders the image with its product hotspots.
 */
class Shopthelook extends \Opencart\System\Engine\Controller {
	/**
	 * @param array $setting the module's settings, passed by the layout
	 */
	public function index(array $setting = []): string {
		if (empty($setting['status']) || empty($setting['image']) || empty($setting['hotspot'])) {
			return '';
		}

		$file = html_entity_decode($setting['image'], ENT_QUOTES, 'UTF-8');

		if (!is_file(DIR_IMAGE . $file)) {
			return '';
		}

		$this->load->language('extension/shopthelook/module/shopthelook');

		$this->load->model('catalog/product');
		$this->load->model('tool/image');

		// Keep the original ratio, so hotspot percentages land on the same spot at any size.
		[$original_width, $original_height] = getimagesize(DIR_IMAGE . $file);

		$width = min(max(200, (int)($setting['width'] ?? 1200)), $original_width);
		$height = (int)round($width * $original_height / max(1, $original_width));

		static $instance = 0;

		$data['id'] = 'stl-' . ++$instance;
		$data['title'] = $setting['title'] ?? '';
		$data['name'] = $setting['name'] ?? '';
		$data['image'] = $this->model_tool_image->resize($file, $width, $height);
		$data['width'] = $width;
		$data['height'] = $height;

		$data['hotspots'] = [];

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

			foreach ($this->model_catalog_product->getOptions($product_info['product_id']) as $option) {
				if ($option['required']) {
					$has_options = true;

					break;
				}
			}

			$data['hotspots'][] = [
				'x'           => (float)$hotspot['x'],
				'y'           => (float)$hotspot['y'],
				'product_id'  => $product_info['product_id'],
				'name'        => $product_info['name'],
				'thumb'       => $this->model_tool_image->resize(html_entity_decode($image, ENT_QUOTES, 'UTF-8'), 120, 120),
				'price'       => $price,
				'special'     => $special,
				'minimum'     => max(1, (int)$product_info['minimum']),
				'has_options' => $has_options,
				'href'        => $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . $product_info['product_id'])
			];
		}

		if (!$data['hotspots']) {
			return '';
		}

		$data['cart'] = $this->url->link('common/cart.info', 'language=' . $this->config->get('config_language'));
		$data['cart_add'] = $this->url->link('checkout/cart.add', 'language=' . $this->config->get('config_language'));

		return $this->load->view('extension/shopthelook/module/shopthelook', $data);
	}
}

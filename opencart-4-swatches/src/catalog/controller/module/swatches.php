<?php
namespace Opencart\Catalog\Controller\Extension\Swatches\Module;
/**
 * Color & Image Swatches: replaces the dropdown or radio list of chosen options with
 * color dots, image tiles or text buttons on the product page. The original select or
 * radio inputs stay in the form (hidden), so add to cart, required checks and option
 * prices work exactly as in core.
 */
class Swatches extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/swatches/module/swatches';

	/**
	 * Event: catalog/view/product/product/after.
	 */
	public function product(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_swatches_status')) {
			return;
		}

		$option_ids = array_map('intval', (array)$this->config->get('module_swatches_option'));

		if (!$option_ids || empty($args['options'])) {
			return;
		}

		$size = max(20, min(80, (int)$this->config->get('module_swatches_size') ?: 36));
		$colors = $this->colors();

		$this->load->model('tool/image');

		$groups = [];
		$value_ids = [];

		foreach ($args['options'] as $option) {
			if (in_array((int)$option['option_id'], $option_ids) && in_array($option['type'], ['select', 'radio']) && !empty($option['product_option_value'])) {
				$groups[] = $option;

				foreach ($option['product_option_value'] as $value) {
					$value_ids[] = (int)$value['option_value_id'];
				}
			}
		}

		if (!$groups) {
			return;
		}

		// The view only has 50x50 copies of the option value images, so read the originals.
		$value_images = [];

		$query = $this->db->query("SELECT `option_value_id`, `image` FROM `" . DB_PREFIX . "option_value` WHERE `option_value_id` IN (" . implode(',', array_unique($value_ids)) . ") AND `image` != ''");

		foreach ($query->rows as $row) {
			$value_images[(int)$row['option_value_id']] = $row['image'];
		}

		$images = $this->config->get('module_swatches_image_swap') ? $this->productImages((int)($this->request->get['product_id'] ?? 0)) : [];

		$data_groups = [];

		foreach ($groups as $option) {
			$values = [];

			foreach ($option['product_option_value'] as $value) {
				$name = html_entity_decode($value['name'], ENT_QUOTES, 'UTF-8');
				$key = mb_strtolower(trim($name));

				$item = [
					'id'    => (int)$value['product_option_value_id'],
					'name'  => $name,
					'price' => $value['price'] ? $value['price_prefix'] . html_entity_decode($value['price'], ENT_QUOTES, 'UTF-8') : '',
					'kind'  => 'text'
				];

				$image = $value_images[(int)$value['option_value_id']] ?? '';

				if ($image && ($resized = $this->model_tool_image->resize($image, $size * 2, $size * 2))) {
					$item['kind'] = 'image';
					$item['image'] = $resized;
				} elseif (isset($colors[$key])) {
					$item['kind'] = 'color';
					$item['color'] = $colors[$key];
				}

				$match = $this->matchImage($name, $images);

				if ($match) {
					$item['index'] = $match['index'];
					$item['thumb'] = $match['thumb'];
					$item['popup'] = $match['popup'];
				}

				$values[] = $item;
			}

			$data_groups[] = [
				'id'     => (int)$option['product_option_id'],
				'type'   => $option['type'],
				'values' => $values
			];
		}

		$data['config'] = json_encode([
			'groups' => $data_groups,
			'shape'  => $this->config->get('module_swatches_shape') == 'square' ? 'square' : 'circle',
			'size'   => $size,
			'label'  => (bool)$this->config->get('module_swatches_label')
		], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

		$html = $this->load->view($this->route, $data);

		$output .= $html;
	}

	/**
	 * The color list from the settings as ['red' => '#d32f2f', ...].
	 */
	private function colors(): array {
		$colors = [];

		foreach (preg_split('/\r\n|\r|\n/', html_entity_decode((string)$this->config->get('module_swatches_colors'), ENT_QUOTES, 'UTF-8')) as $line) {
			if (preg_match('/^([^=]+)=\s*(#(?:[0-9a-f]{3}|[0-9a-f]{6}))\s*$/i', trim($line), $match)) {
				$colors[mb_strtolower(trim($match[1]))] = strtolower($match[2]);
			}
		}

		return $colors;
	}

	/**
	 * The main image and additional images, with the file name and both display sizes.
	 */
	private function productImages(int $product_id): array {
		if (!$product_id) {
			return [];
		}

		$this->load->model('catalog/product');

		$product = $this->model_catalog_product->getProduct($product_id);

		if (!$product) {
			return [];
		}

		$files = [];

		if ($product['image']) {
			$files[] = $product['image'];
		}

		foreach ($this->model_catalog_product->getImages($product_id) as $row) {
			$files[] = $row['image'];
		}

		$images = [];

		foreach ($files as $file) {
			$thumb = $this->model_tool_image->resize($file, (int)$this->config->get('config_image_thumb_width'), (int)$this->config->get('config_image_thumb_height'));

			if ($thumb) {
				$images[] = [
					// Position in the gallery: 0 is the main image, 1+ the additional images in core order.
					'index' => count($images),
					'file'  => html_entity_decode($file, ENT_QUOTES, 'UTF-8'),
					'thumb' => $thumb,
					'popup' => $this->model_tool_image->resize($file, (int)$this->config->get('config_image_popup_width'), (int)$this->config->get('config_image_popup_height'))
				];
			}
		}

		return $images;
	}

	/**
	 * The first image whose file name contains the value name as whole words:
	 * "Navy Blue" matches tee-navy-blue.jpg and Tee_Navy_Blue_2.png, but "Red" does not match shredder.jpg.
	 */
	private function matchImage(string $name, array $images): array {
		$slug = trim(preg_replace('/[^a-z0-9]+/', '-', mb_strtolower($name)), '-');

		if ($slug === '') {
			return [];
		}

		foreach ($images as $image) {
			$base = mb_strtolower(pathinfo($image['file'], PATHINFO_FILENAME));
			$words = '-' . trim(preg_replace('/[^a-z0-9]+/', '-', $base), '-') . '-';

			if (str_contains($words, '-' . $slug . '-')) {
				return $image;
			}
		}

		return [];
	}
}

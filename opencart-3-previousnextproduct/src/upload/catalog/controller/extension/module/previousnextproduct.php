<?php
/**
 * PreviousNextProduct for OpenCart 3.0.5.1: storefront Prev/Next navigation + hover tooltip.
 */
class ControllerExtensionModulePreviousnextproduct extends Controller {
	private $route = 'extension/module/previousnextproduct';

	private function setting(string $key, $default) {
		$value = $this->config->get('module_previousnextproduct_' . $key);

		return ($value === '' || $value === null) ? $default : $value;
	}

	/**
	 * Event: catalog/view/product/product/after
	 */
	public function render(&$route, &$args, &$output): void {
		if (!$this->config->get('module_previousnextproduct_status')) {
			return;
		}

		$product_id = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));

		if (!$product_id) {
			return;
		}

		$this->load->model($this->route);
		$this->load->model('tool/image');
		$this->load->language($this->route);

		$use_filter = (bool)$this->setting('use_filter', 1);
		$sort_by = (string)$this->setting('sort_by', 'default');
		$sort_order = (string)$this->setting('sort_order', 'ASC') === 'DESC' ? 'DESC' : 'ASC';

		$context = array(
			'path'            => $use_filter ? (string)($this->request->get['path'] ?? '') : '',
			'filter'          => $use_filter ? (string)($this->request->get['filter'] ?? '') : '',
			'manufacturer_id' => $use_filter ? (int)($this->request->get['manufacturer_id'] ?? 0) : 0,
			'search'          => $use_filter ? (string)($this->request->get['search'] ?? '') : '',
			'tag'             => $use_filter ? (string)($this->request->get['tag'] ?? '') : '',
			'sort'            => $sort_by,
			'order'           => $sort_order
		);

		if ($use_filter && !empty($this->request->get['sort'])) {
			$url_sort = (string)$this->request->get['sort'];
			if (strpos($url_sort, 'name') !== false) {
				$context['sort'] = 'name';
			} elseif (strpos($url_sort, 'price') !== false) {
				$context['sort'] = 'price';
			} elseif (strpos($url_sort, 'rating') !== false) {
				$context['sort'] = 'rating';
			} elseif (strpos($url_sort, 'model') !== false) {
				$context['sort'] = 'model';
			}
		}

		if ($use_filter && !empty($this->request->get['order'])) {
			$context['order'] = strtoupper((string)$this->request->get['order']) === 'DESC' ? 'DESC' : 'ASC';
		}

		$adjacent = $this->model_extension_module_previousnextproduct->getAdjacentProducts($product_id, $context);

		if (!$adjacent['prev'] && !$adjacent['next']) {
			return;
		}

		$show_image = (bool)$this->setting('show_image', 1);
		$width = max(30, min(200, (int)$this->setting('image_width', 70)));
		$height = max(30, min(200, (int)$this->setting('image_height', 70)));

		$query_suffix = '';
		if ($context['path'] !== '') {
			$query_suffix .= '&path=' . urlencode($context['path']);
		}
		if ($context['filter'] !== '') {
			$query_suffix .= '&filter=' . urlencode($context['filter']);
		}
		if ($context['manufacturer_id']) {
			$query_suffix .= '&manufacturer_id=' . $context['manufacturer_id'];
		}
		if ($context['search'] !== '') {
			$query_suffix .= '&search=' . urlencode($context['search']);
		}
		if ($context['tag'] !== '') {
			$query_suffix .= '&tag=' . urlencode($context['tag']);
		}
		if ($use_filter && !empty($this->request->get['sort'])) {
			$query_suffix .= '&sort=' . urlencode((string)$this->request->get['sort']);
		}
		if ($use_filter && !empty($this->request->get['order'])) {
			$query_suffix .= '&order=' . urlencode($context['order']);
		}

		$formatItem = function ($item) use ($show_image, $width, $height, $query_suffix) {
			if (!$item) {
				return null;
			}

			$price_text = '';
			if ($this->customer->isLogged() || !$this->config->get('config_customer_price')) {
				$raw_price = $item['special'] !== null ? (float)$item['special'] : (float)$item['price'];
				$price_text = $this->currency->format(
					$this->tax->calculate($raw_price, (int)$item['tax_class_id'], (bool)$this->config->get('config_tax')),
					$this->session->data['currency']
				);
			}

			$thumb = '';
			if ($show_image && !empty($item['image']) && is_file(DIR_IMAGE . html_entity_decode($item['image'], ENT_QUOTES, 'UTF-8'))) {
				$thumb = $this->model_tool_image->resize(html_entity_decode($item['image'], ENT_QUOTES, 'UTF-8'), $width, $height);
			} elseif ($show_image) {
				$thumb = $this->model_tool_image->resize('no_image.png', $width, $height);
			}

			return array(
				'product_id' => (int)$item['product_id'],
				'name'       => html_entity_decode((string)$item['name'], ENT_QUOTES, 'UTF-8'),
				'price'      => $price_text,
				'thumb'      => $thumb,
				'href'       => html_entity_decode($this->url->link('product/product', ltrim($query_suffix, '&') . ($query_suffix !== '' ? '&' : '') . 'product_id=' . (int)$item['product_id']), ENT_QUOTES, 'UTF-8')
			);
		};

		$position = (string)$this->setting('position', 'above_title');
		$skin = (string)$this->setting('skin', 'modern');
		$custom_css = html_entity_decode((string)$this->setting('custom_css', ''), ENT_QUOTES, 'UTF-8');
		$custom_css = preg_replace('#</?(?:style|script)[^>]*>#i', '', $custom_css);

		$data = array(
			'prev'         => $formatItem($adjacent['prev']),
			'next'         => $formatItem($adjacent['next']),
			'position'     => $position,
			'skin'         => in_array($skin, array('classic', 'modern', 'minimal'), true) ? $skin : 'modern',
			'tooltip'      => (bool)$this->setting('tooltip', 1),
			'show_image'   => $show_image,
			'image_width'  => $width,
			'image_height' => $height,
			'custom_css'   => trim((string)$custom_css),
			'text_prev'    => $this->language->get('text_prev'),
			'text_next'    => $this->language->get('text_next'),
			'index_label'  => sprintf($this->language->get('text_position'), $adjacent['index'] + 1, $adjacent['total'])
		);

		$html = $this->load->view($this->route, $data);

		if ($position === 'floating') {
			$output .= $html;

			return;
		}

		if ($position === 'below_cart') {
			if (preg_match('/<button[^>]*id=["\']button-cart["\'][^>]*>.*?<\/button>/is', $output, $m, PREG_OFFSET_CAPTURE)) {
				$pos = $m[0][1] + strlen($m[0][0]);
				$output = substr_replace($output, $html, $pos, 0);

				return;
			}
		}

		if ($position === 'above_tabs') {
			if (preg_match('/<ul[^>]*class=["\'][^"\']*nav-tabs[^"\']*["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
				$output = substr_replace($output, $html, $m[0][1], 0);

				return;
			}
		}

		if (preg_match('/<h1\b[^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $m[0][1], 0);

			return;
		}

		$output = $html . $output;
	}
}

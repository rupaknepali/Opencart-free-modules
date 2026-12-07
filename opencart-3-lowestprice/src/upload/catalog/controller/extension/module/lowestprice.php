<?php
/**
 * Lowest Price in the Last 30 Days (EU Omnibus) for OpenCart 3: the note under the special price.
 */
class ControllerExtensionModuleLowestprice extends Controller {
	/**
	 * The note for one product, or '' when the product is not on special (or there is nothing to show).
	 */
	private function note(int $product_id): string {
		$this->load->model('extension/module/lowestprice');

		$this->model_extension_module_lowestprice->daily();

		$group = (int)$this->config->get('config_customer_group_id');

		$product = $this->model_extension_module_lowestprice->getProduct($product_id, $group);

		if (!$product || $product['special'] === null) {
			return '';
		}

		$days = (int)$this->config->get('module_lowestprice_days') ?: 30;

		$prior = $this->model_extension_module_lowestprice->getPrior($product_id, $group, (float)$product['special'], $days);

		if ($prior) {
			$value = $prior['price'];
		} elseif ($this->config->get('module_lowestprice_short') != 'hide') {
			$value = (float)$product['price'];
		} else {
			return '';
		}

		$price = $this->currency->format($this->tax->calculate($value, (int)$product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		$texts = (array)$this->config->get('module_lowestprice_text');
		$language_id = (int)$this->config->get('config_language_id');
		$text = isset($texts[$language_id]) ? trim((string)$texts[$language_id]) : '';

		if ($text === '') {
			$this->load->language('extension/module/lowestprice');

			$text = $this->language->get('text_lowestprice_note');
		}

		return str_replace(array('{days}', '{price}'), array($days, $price), htmlspecialchars(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'));
	}

	/**
	 * catalog/view/product/product/after: the note goes under the special price.
	 */
	public function product(&$route, &$args, &$output): void {
		if (!$this->config->get('module_lowestprice_status') || empty($args['special']) || empty($args['product_id'])) {
			return;
		}

		$note = $this->note((int)$args['product_id']);

		// Default theme: <li><span style="text-decoration: line-through;">..</span></li> <li><h2>special</h2></li>
		$pos = strpos($output, 'text-decoration: line-through;');

		if ($note === '' || $pos === false) {
			return;
		}

		$h2 = strpos($output, '</h2>', $pos);
		$li = $h2 !== false ? strpos($output, '</li>', $h2) : false;

		if ($li !== false) {
			$output = substr_replace($output, '<li class="lowestprice text-muted" style="font-size: 12px; margin-bottom: 8px;">' . $note . '</li>', $li + strlen('</li>'), 0);
		}
	}

	/**
	 * catalog/view/product/* /after and catalog/view/extension/module/* /after: the note in category, search,
	 * specials and manufacturer pages, related products and product modules. Each product's link is found in
	 * the page, and the note goes at the end of the price that follows it.
	 */
	public function lists(&$route, &$args, &$output): void {
		if (!$this->config->get('module_lowestprice_status') || !$this->config->get('module_lowestprice_list') || empty($args['products']) || !is_array($args['products'])) {
			return;
		}

		foreach ($args['products'] as $product) {
			if (empty($product['special']) || empty($product['product_id']) || empty($product['href'])) {
				continue;
			}

			$note = $this->note((int)$product['product_id']);

			$pos = strpos($output, $product['href']);
			$price = $pos !== false ? strpos($output, '<p class="price">', $pos) : false;
			$end = $price !== false ? strpos($output, '</p>', $price) : false;

			if ($note !== '' && $end !== false) {
				$output = substr_replace($output, '<span class="lowestprice" style="display: block; font-size: 12px; font-weight: normal; color: #777;">' . $note . '</span>', $end, 0);
			}
		}
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Lowestprice\Module;
/**
 * Lowest Price in the Last 30 Days (EU Omnibus): the note under the special price.
 */
class Lowestprice extends \Opencart\System\Engine\Controller {
	/**
	 * The note for one product, or '' when the product is not on special (or there is nothing to show).
	 */
	private function note(int $product_id): string {
		$this->load->model('extension/lowestprice/module/lowestprice');

		$this->model_extension_lowestprice_module_lowestprice->daily();

		$group = (int)$this->config->get('config_customer_group_id');

		$product = $this->model_extension_lowestprice_module_lowestprice->getProduct($product_id, $group);

		if (!$product || $product['special'] === null) {
			return '';
		}

		$days = (int)$this->config->get('module_lowestprice_days') ?: 30;

		$prior = $this->model_extension_lowestprice_module_lowestprice->getPrior($product_id, $group, (float)$product['special'], $days);

		if ($prior) {
			$value = $prior['price'];
		} elseif ($this->config->get('module_lowestprice_short') != 'hide') {
			$value = (float)$product['price'];
		} else {
			return '';
		}

		$price = $this->currency->format($this->tax->calculate($value, (int)$product['tax_class_id'], $this->config->get('config_tax')), $this->session->data['currency']);

		$texts = (array)$this->config->get('module_lowestprice_text');
		$text = trim((string)($texts[(int)$this->config->get('config_language_id')] ?? ''));

		if ($text === '') {
			$this->load->language('extension/lowestprice/module/lowestprice', 'lowestprice');

			$text = $this->language->get('lowestprice_text_lowest');
		}

		return str_replace(['{days}', '{price}'], [$days, $price], htmlspecialchars(html_entity_decode($text, ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8'));
	}

	/**
	 * catalog/view/product/product/after: the note goes under the special price.
	 */
	public function product(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_lowestprice_status') || empty($args['special']) || empty($args['product_id'])) {
			return;
		}

		$note = $this->note((int)$args['product_id']);

		if ($note === '') {
			return;
		}

		// Default markup: <li><span class="price-old">..</span></li><li><h2><span class="price-new">..</span></h2></li>
		$pos = strpos($output, 'class="price-new"');

		if ($pos === false) {
			return;
		}

		$end = strpos($output, '</h2></li>', $pos);

		if ($end !== false) {
			$output = substr_replace($output, '<li class="lowestprice text-muted small mb-2">' . $note . '</li>', $end + strlen('</h2></li>'), 0);
		} elseif (($end = strpos($output, '</span>', $pos)) !== false) {
			$output = substr_replace($output, '<br/><small class="lowestprice text-muted">' . $note . '</small>', $end + strlen('</span>'), 0);
		}
	}

	/**
	 * catalog/view/product/thumb/after: the note in category, search and other product lists.
	 */
	public function thumb(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_lowestprice_status') || !$this->config->get('module_lowestprice_list') || empty($args['special']) || empty($args['product_id'])) {
			return;
		}

		$note = $this->note((int)$args['product_id']);

		$pos = strpos($output, '<div class="price">');

		if ($note === '' || $pos === false) {
			return;
		}

		$end = strpos($output, '</div>', $pos);

		if ($end !== false) {
			$output = substr_replace($output, '<span class="lowestprice d-block small text-muted">' . $note . '</span>', $end, 0);
		}
	}
}

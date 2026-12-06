<?php
namespace Opencart\Catalog\Controller\Extension\Moresort\Startup;
/**
 * More Sort Options: Best Sellers, Newest and Most Reviewed in the "Sort By" list.
 */
class Moresort extends \Opencart\System\Engine\Controller {
	// Pages with a product list that uses getProducts().
	private array $pages = ['product/category', 'product/search', 'product/manufacturer.info', 'product/manufacturer|info'];

	/**
	 * Startup action: runs on every storefront request, before the page controller.
	 */
	public function index(): void {
		if (!$this->config->get('module_moresort_status')) {
			return;
		}

		$route = (string)($this->request->get['route'] ?? '');

		if (!in_array($route, $this->pages)) {
			return;
		}

		// A different default sort order, used when the shopper hasn't picked one.
		$default = (string)$this->config->get('module_moresort_default');

		if (!isset($this->request->get['sort']) && $default && $this->config->get('module_moresort_' . $default)) {
			$this->request->get['sort'] = $default == 'newest' ? 'p.date_added' : $default;
			$this->request->get['order'] = 'DESC';
		}

		$sort = (string)($this->request->get['sort'] ?? '');

		if ($sort == 'sales' && $this->config->get('module_moresort_sales')) {
			$statuses = array_map('intval', array_merge((array)$this->config->get('config_processing_status'), (array)$this->config->get('config_complete_status')));
			$days = (int)$this->config->get('module_moresort_days');

			// Units sold in orders that reached a processing or complete status.
			$expression = "(SELECT COALESCE(SUM(`op`.`quantity`), 0) FROM `" . DB_PREFIX . "order_product` `op` INNER JOIN `" . DB_PREFIX . "order` `o` ON (`o`.`order_id` = `op`.`order_id`) WHERE `op`.`product_id` = `p`.`product_id` AND `o`.`order_status_id` IN (" . implode(',', $statuses ?: [0]) . ")" . ($days > 0 ? " AND `o`.`date_added` >= DATE_SUB(NOW(), INTERVAL " . $days . " DAY)" : "") . ")";
		} elseif ($sort == 'reviews' && $this->config->get('module_moresort_reviews')) {
			// Approved reviews only.
			$expression = "(SELECT COUNT(*) FROM `" . DB_PREFIX . "review` `r2` WHERE `r2`.`product_id` = `p`.`product_id` AND `r2`.`status` = '1')";
		} else {
			// Newest uses OpenCart's own p.date_added sort, so nothing to change here.
			return;
		}

		require_once DIR_EXTENSION . 'moresort/system/library/moresort.php';

		$this->registry->set('db', new \Opencart\Extension\Moresort\System\Library\Db($this->registry->get('db'), $expression));
		$this->registry->set('cache', new \Opencart\Extension\Moresort\System\Library\Cache($this->registry->get('cache'), $expression));
	}

	/**
	 * Triggers: catalog/view/product/category/before, product/search/before, product/manufacturer_info/before
	 *
	 * Adds the new choices to the "Sort By" list, right after "Default".
	 */
	public function sorts(string &$route, array &$args, string &$code = ''): void {
		if (!$this->config->get('module_moresort_status') || empty($args['sorts'])) {
			return;
		}

		$this->load->language('extension/moresort/module/moresort', 'moresort');

		// Build the new links from the "Default" link, which already carries the page's filters.
		$base = '';
		$position = 0;

		foreach ($args['sorts'] as $i => $sort) {
			if ($sort['value'] == 'p.sort_order-ASC') {
				$base = $sort['href'];
				$position = $i + 1;

				break;
			}
		}

		if (!$base) {
			return;
		}

		$options = [];

		foreach (['sales' => 'sales', 'newest' => 'p.date_added', 'reviews' => 'reviews'] as $key => $value) {
			if ($this->config->get('module_moresort_' . $key)) {
				$href = preg_replace('/(sort=)[^&]*/', '${1}' . $value, $base);
				$href = preg_replace('/(order=)[^&]*/', '${1}DESC', $href);

				$options[] = [
					'text'  => $this->language->get('moresort_text_' . $key),
					'value' => $value . '-DESC',
					'href'  => $href
				];
			}
		}

		array_splice($args['sorts'], $position, 0, $options);
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Aiguide\Module;
/**
 * Catalog Controller for AIGuide: injects AI Buying Guide & Spec Advisor card + GEO Q&A schema on category pages.
 */
class Aiguide extends \Opencart\System\Engine\Controller {
	public function injectCategoryGuide(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aiguide_status')) {
			return;
		}
		$path = (string)($this->request->get['path'] ?? '');
		if ($path === '') return;
		$parts = explode('_', $path);
		$categoryId = (int)end($parts);
		if ($categoryId <= 0) return;

		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aiguide_category'")->row;
		if (!$tbl) return;

		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aiguide_category` WHERE `category_id` = '" . $categoryId . "' LIMIT 1")->row;
		if (!$row) return;

		$card = '<div id="aiguide-category-box" class="card border-info mb-4"><div class="card-header bg-info-subtle fw-semibold">'
			. '<i class="fa-solid fa-book-open-reader me-1"></i> AI Buying Guide &amp; Spec Advisor &mdash; ' . htmlspecialchars((string)$row['category_name'], ENT_QUOTES, 'UTF-8')
			. ' <span class="badge bg-info text-dark ms-2">' . (int)$row['product_count'] . ' Models Compared</span></div>'
			. '<div class="card-body">' . $row['guide_html'] . '</div></div>';

		if ((int)$this->config->get('module_aiguide_show_faq') && !empty($row['faq_json'])) {
			$card .= '<script type="application/ld+json">' . $row['faq_json'] . '</script>';
		}

		$pos = stripos($output, '<div id="product-list"');
		if ($pos === false) {
			$pos = stripos($output, '<div id="display-control"');
		}
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos, 0);
		} else {
			$posFooter = stripos($output, '{{ footer }}');
			$output = $posFooter !== false ? substr_replace($output, $card, $posFooter, 0) : ($output . $card);
		}
	}
}

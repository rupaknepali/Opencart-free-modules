<?php
/**
 * Catalog Controller for OC3 AIGuide: injects AI Buying Guide & Spec Advisor panel + GEO Q&A schema.
 */
class ControllerExtensionModuleAiguide extends Controller {
	public function injectCategoryGuide(&$route, &$args, &$output) {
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

		$card = '<div id="aiguide-category-box" class="panel panel-info" style="margin-bottom:20px;">'
			. '<div class="panel-heading"><strong><i class="fa fa-book"></i> AI Buying Guide &amp; Spec Advisor &mdash; ' . htmlspecialchars((string)$row['category_name'], ENT_QUOTES, 'UTF-8') . '</strong>'
			. ' <span class="label label-info pull-right">' . (int)$row['product_count'] . ' Models Compared</span></div>'
			. '<div class="panel-body">' . $row['guide_html'] . '</div></div>';

		if ((int)$this->config->get('module_aiguide_show_faq') && !empty($row['faq_json'])) {
			$card .= '<script type="application/ld+json">' . $row['faq_json'] . '</script>';
		}

		$pl = stripos($output, 'product-layout');
		if ($pl !== false) {
			$rowPos = strripos(substr($output, 0, $pl), '<div class="row">');
			if ($rowPos !== false) {
				$output = substr_replace($output, $card, $rowPos, 0);
				return;
			}
		}
		$output .= $card;
	}
}

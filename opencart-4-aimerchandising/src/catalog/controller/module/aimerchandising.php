<?php
namespace Opencart\Catalog\Controller\Extension\Aimerchandising\Module;
/**
 * Catalog Controller for AIMerchandising: injects PDP merchandising pill and Category hero picks banner.
 */
class Aimerchandising extends \Opencart\System\Engine\Controller {
	public function injectProductBadge(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aimerchandising_status') || !(int)$this->config->get('module_aimerchandising_show_badges')) {
			return;
		}
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aimerchandising_score'")->row;
		if (!$tbl) {
			return;
		}
		$sc = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aimerchandising_score` WHERE `product_id` = '" . $pid . "' AND `stock_qty` > 0 LIMIT 1")->row;
		if (!$sc || trim((string)$sc['badge_label']) === '') {
			return;
		}
		$pill = '<div id="aimerchandising-badge" class="alert alert-warning py-2 px-3 my-2 d-flex align-items-center justify-content-between">'
			. '<span><i class="fa-solid fa-award me-2"></i><strong>' . htmlspecialchars((string)$sc['badge_label'], ENT_QUOTES, 'UTF-8') . '</strong></span>'
			. '<span class="badge bg-dark">Catalog Rank #' . (int)$sc['new_sort_order'] . '</span></div>';

		if (preg_match('/<div[^>]*id=["\']product["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $pill, $m[0][1], 0);
		} else {
			$output .= $pill;
		}
	}

	public function injectCategoryHighlights(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aimerchandising_status') || !(int)$this->config->get('module_aimerchandising_show_badges')) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aimerchandising_score'")->row;
		if (!$tbl) {
			return;
		}
		$path = (string)($this->request->get['path'] ?? '');
		$parts = array_filter(explode('_', $path));
		$catId = $parts ? (int)end($parts) : 0;
		$langId = (int)$this->config->get('config_language_id');

		$whereCat = $catId > 0 ? "INNER JOIN `" . DB_PREFIX . "product_to_category` ptc ON (ptc.product_id = sc.product_id AND ptc.category_id = '" . $catId . "')" : '';
		$picks = $this->db->query("SELECT sc.*, pd.name, p.price
			FROM `" . DB_PREFIX . "aimerchandising_score` sc
			INNER JOIN `" . DB_PREFIX . "product` p ON (p.product_id = sc.product_id AND p.status = '1' AND p.quantity > 0)
			" . $whereCat . "
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = sc.product_id AND pd.language_id = '" . $langId . "')
			WHERE sc.badge_label != ''
			ORDER BY sc.new_sort_order ASC LIMIT 3")->rows;
		if (!$picks) {
			return;
		}

		$chips = '';
		foreach ($picks as $pk) {
			$cleanName = html_entity_decode((string)$pk['name'], ENT_QUOTES, 'UTF-8');
			$href = $this->url->link('product/product', 'language=' . $this->config->get('config_language') . '&product_id=' . (int)$pk['product_id']);
			$priceTxt = $this->currency->format((float)$pk['price'], $this->session->data['currency']);
			$chips .= '<a href="' . $href . '" class="btn btn-sm btn-light border me-2 mb-1">'
				. '<span class="badge bg-warning text-dark me-1">' . htmlspecialchars((string)$pk['badge_label'], ENT_QUOTES, 'UTF-8') . '</span> '
				. htmlspecialchars($cleanName, ENT_QUOTES, 'UTF-8') . ' (' . htmlspecialchars($priceTxt, ENT_QUOTES, 'UTF-8') . ')</a>';
		}
		$bar = '<div id="aimerchandising-cat-bar" class="card border-warning mb-3"><div class="card-body py-2">'
			. '<div class="small fw-semibold mb-1"><i class="fa-solid fa-fire text-warning me-1"></i> AI Merchandising Top Picks</div>' . $chips
			. '</div></div>';

		$pos = strpos($output, '<div id="product-list"');
		if ($pos !== false) {
			$output = substr_replace($output, $bar, $pos, 0);
		}
	}
}

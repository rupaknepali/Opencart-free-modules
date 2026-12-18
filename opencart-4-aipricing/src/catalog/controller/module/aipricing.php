<?php
namespace Opencart\Catalog\Controller\Extension\Aipricing\Module;
/**
 * Catalog Controller for AIPricing: displays clearance value badge when an overstock price markdown is active.
 */
class Aipricing extends \Opencart\System\Engine\Controller {
	public function injectBadge(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aipricing_status') || !(int)$this->config->get('module_aipricing_show_badge')) {
			return;
		}
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aipricing_proposal'")->row;
		if (!$tbl) {
			return;
		}
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aipricing_proposal` WHERE `product_id` = '" . $pid . "' AND `status` = 'applied' AND `action_type` = 'OVERSTOCK' LIMIT 1")->row;
		if (!$row) {
			return;
		}
		$savePct = $row['current_price'] > 0 ? round(((float)$row['current_price'] - (float)$row['proposed_price']) / (float)$row['current_price'] * 100) : 0;
		$pill = '<div id="aipricing-badge" class="alert alert-info py-2 px-3 my-2 small">'
			. '<i class="fa-solid fa-tag me-2"></i><strong>Smart Overstock Markdown:</strong> Reduced by <strong>' . (int)$savePct . '%</strong> while excess inventory lasts.'
			. '</div>';
		if (preg_match('/<div[^>]*id=["\']product["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $pill, $m[0][1], 0);
		}
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Airfm\Module;
/**
 * Catalog Controller for AIRFM: renders loyalty tier & retention perk banner inside My Account dashboard.
 */
class Airfm extends \Opencart\System\Engine\Controller {
	public function injectAccountTier(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_airfm_status') || !(int)$this->config->get('module_airfm_show_account') || !$this->customer->isLogged()) {
			return;
		}
		$cid = (int)$this->customer->getId();
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "airfm_segment'")->row;
		if (!$tbl) {
			return;
		}
		$seg = $this->db->query("SELECT * FROM `" . DB_PREFIX . "airfm_segment` WHERE `customer_id` = '" . $cid . "' LIMIT 1")->row;
		if (!$seg) {
			return;
		}
		$reward = $seg['last_action'] ? '<div class="small text-success mt-1"><i class="fa-solid fa-ticket me-1"></i> Active Reward: <strong>' . htmlspecialchars((string)$seg['last_action'], ENT_QUOTES, 'UTF-8') . '</strong></div>' : '';
		$card = '<div id="airfm-account-tier" class="alert alert-primary my-3">'
			. '<div class="d-flex justify-content-between align-items-center">'
			. '<span><i class="fa-solid fa-crown me-2"></i><strong>Loyalty Segment:</strong> ' . htmlspecialchars((string)$seg['segment_label'], ENT_QUOTES, 'UTF-8') . ' &bull; RFM <code>' . htmlspecialchars((string)$seg['rfm_score'], ENT_QUOTES, 'UTF-8') . '</code></span>'
			. '<span class="badge bg-dark">' . (int)$seg['order_count'] . ' Orders</span></div>'
			. $reward . '</div>';

		$pos = strpos($output, '<h2>');
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos, 0);
		} else {
			$output = $card . $output;
		}
	}
}

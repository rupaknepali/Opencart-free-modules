<?php
class ControllerExtensionModuleAirfm extends Controller {
	public function injectAccountTier(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_airfm_status') || !(int)$this->config->get('module_airfm_show_account') || !$this->customer->isLogged()) return;
		$cid = (int)$this->customer->getId();
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "airfm_segment'")->row;
		if (!$tbl) return;
		$seg = $this->db->query("SELECT * FROM `" . DB_PREFIX . "airfm_segment` WHERE `customer_id` = '" . $cid . "' LIMIT 1")->row;
		if (!$seg) return;
		$reward = $seg['last_action'] ? '<div class="small text-success" style="margin-top:4px;"><i class="fa fa-ticket"></i> Active Reward: <strong>' . htmlspecialchars((string)$seg['last_action'], ENT_QUOTES, 'UTF-8') . '</strong></div>' : '';
		$card = '<div id="airfm-account-tier" class="alert alert-info" style="margin:12px 0;"><div><i class="fa fa-star"></i> <strong>Loyalty Segment:</strong> ' . htmlspecialchars((string)$seg['segment_label'], ENT_QUOTES, 'UTF-8') . ' &bull; RFM <code>' . htmlspecialchars((string)$seg['rfm_score'], ENT_QUOTES, 'UTF-8') . '</code> <span class="label label-default pull-right">' . (int)$seg['order_count'] . ' Orders</span></div>' . $reward . '</div>';
		$pos = strpos($output, '<h2>');
		if ($pos !== false) $output = substr_replace($output, $card, $pos, 0);
		else $output = $card . $output;
	}
}

<?php
class ControllerExtensionModuleAiforecast extends Controller {
	public function injectProductUrgency(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aiforecast_status') || !(int)$this->config->get('module_aiforecast_scarcity_badge')) return;
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) return;
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aiforecast_row'")->row;
		if (!$tbl) return;
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aiforecast_row` WHERE `product_id` = '" . $pid . "' AND `stock_qty` > 0 AND `sold_30d` > 0 AND `risk_status` IN ('REORDER NOW','WATCH') LIMIT 1")->row;
		if (!$row) return;
		$pill = '<div id="aiforecast-urgency" class="alert alert-danger" style="padding:8px 12px;margin:10px 0;clear:both;"><i class="fa fa-fire"></i> <strong>Fast Mover Alert:</strong> At current demand (' . (int)$row['sold_30d'] . ' sold this month), stock is projected for ~<strong>' . (int)$row['days_left'] . ' days</strong>.</div>';
		if (preg_match('/<div[^>]*id=["\']product["\'][^>]*>/i', $output, $m, PREG_OFFSET_CAPTURE)) $output = substr_replace($output, $pill, $m[0][1], 0);
	}
}

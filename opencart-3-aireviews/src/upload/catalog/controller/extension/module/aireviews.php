<?php
class ControllerExtensionModuleAireviews extends Controller {
	public function injectSummary(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aireviews_status')) return;
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) return;
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aireviews_summary'")->row;
		if (!$tbl) return;
		$s = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aireviews_summary` WHERE `product_id` = '" . $pid . "' LIMIT 1")->row;
		if (!$s) return;
		$heading = trim((string)$this->config->get('module_aireviews_heading')) ?: 'AI Customer Review Summary';
		$card = '<div id="aireviews-summary-card" class="panel panel-success" style="margin-bottom:15px;">'
			. '<div class="panel-heading clearfix"><strong><i class="fa fa-magic"></i> ' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong><span class="label label-default pull-right">' . (int)$s['sentiment_pct'] . '% Positive (' . (int)$s['review_count'] . ' reviews)</span></div>'
			. '<div class="panel-body"><p>' . htmlspecialchars((string)$s['summary_text'], ENT_QUOTES, 'UTF-8') . '</p>'
			. '<div class="small"><span class="label label-success">Pros</span> ' . htmlspecialchars((string)$s['pros_text'], ENT_QUOTES, 'UTF-8')
			. ' &nbsp; <span class="label label-default">Notes</span> ' . htmlspecialchars((string)$s['cons_text'], ENT_QUOTES, 'UTF-8') . '</div></div></div>';
		$pos = strpos($output, '<div id="review"');
		if ($pos !== false) $output = substr_replace($output, $card, $pos, 0);
	}
}

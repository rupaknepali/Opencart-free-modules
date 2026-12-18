<?php
namespace Opencart\Catalog\Controller\Extension\Aireviews\Module;
/**
 * Catalog Controller for AIReviews: injects Pros/Cons/Sentiment summary inside PDP review tab.
 */
class Aireviews extends \Opencart\System\Engine\Controller {
	public function injectSummary(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aireviews_status')) {
			return;
		}
		$pid = (int)($args['product_id'] ?? ($this->request->get['product_id'] ?? 0));
		if ($pid <= 0) {
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aireviews_summary'")->row;
		if (!$tbl) {
			return;
		}
		$s = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aireviews_summary` WHERE `product_id` = '" . $pid . "' LIMIT 1")->row;
		if (!$s) {
			return;
		}
		$heading = trim((string)$this->config->get('module_aireviews_heading')) ?: 'AI Customer Review Summary';
		$card = '<div id="aireviews-summary-card" class="card border-success mb-3">'
			. '<div class="card-header bg-success text-white d-flex justify-content-between align-items-center">'
			. '<span><i class="fa-solid fa-wand-magic-sparkles me-2"></i><strong>' . htmlspecialchars($heading, ENT_QUOTES, 'UTF-8') . '</strong></span>'
			. '<span class="badge bg-light text-dark">' . (int)$s['sentiment_pct'] . '% Positive (' . (int)$s['review_count'] . ' reviews)</span></div>'
			. '<div class="card-body">'
			. '<p class="mb-2">' . htmlspecialchars((string)$s['summary_text'], ENT_QUOTES, 'UTF-8') . '</p>'
			. '<div class="small"><span class="badge bg-success me-1">Pros</span> ' . htmlspecialchars((string)$s['pros_text'], ENT_QUOTES, 'UTF-8')
			. ' &nbsp; <span class="badge bg-secondary me-1">Notes</span> ' . htmlspecialchars((string)$s['cons_text'], ENT_QUOTES, 'UTF-8') . '</div>'
			. '</div></div>';

		$pos = strpos($output, '<div id="review"');
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos, 0);
		}
	}
}

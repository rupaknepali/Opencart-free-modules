<?php
namespace Opencart\Catalog\Controller\Extension\Aidigest\Module;
/**
 * Catalog Controller for AIDigest: token-protected cron briefing snapshot endpoint.
 */
class Aidigest extends \Opencart\System\Engine\Controller {
	public function cron(): void {
		$expected = trim((string)$this->config->get('module_aidigest_cron_key'));
		$given = trim((string)($this->request->get['key'] ?? ''));
		$this->response->addHeader('Content-Type: application/json');
		if (!(int)$this->config->get('module_aidigest_status') || $expected === '' || !hash_equals($expected, $given)) {
			$this->response->setOutput(json_encode(['error' => 'Invalid or disabled cron key']));
			return;
		}
		$tbl = $this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "aidigest_brief'")->row;
		if (!$tbl) {
			$this->response->setOutput(json_encode(['error' => 'Briefing table not initialized']));
			return;
		}
		$q24 = $this->db->query("SELECT COUNT(*) AS cnt, COALESCE(SUM(total), 0) AS rev FROM `" . DB_PREFIX . "order` WHERE `order_status_id` > '0' AND `date_added` >= DATE_SUB(NOW(), INTERVAL 24 HOUR)")->row;
		$pending = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "order` WHERE `order_status_id` = '1'")->row['c'] ?? 0);
		$lowCount = (int)($this->db->query("SELECT COUNT(*) AS c FROM `" . DB_PREFIX . "product` WHERE `status` = '1' AND `quantity` <= 5")->row['c'] ?? 0);
		$summary = sprintf('Cron snapshot: %d orders (24h), %d pending, %d low-stock SKUs.', (int)$q24['cnt'], $pending, $lowCount);
		$this->db->query("INSERT INTO `" . DB_PREFIX . "aidigest_brief` SET `brief_date` = CURDATE(), `orders_24h` = '" . (int)$q24['cnt'] . "', `revenue_24h` = '" . (float)$q24['rev'] . "', `pending_orders` = '" . $pending . "', `low_stock_count` = '" . $lowCount . "', `summary_html` = '', `ai_narrative` = '" . $this->db->escape($summary) . "', `date_generated` = NOW()");
		$this->response->setOutput(json_encode(['ok' => true, 'summary' => $summary]));
	}
}

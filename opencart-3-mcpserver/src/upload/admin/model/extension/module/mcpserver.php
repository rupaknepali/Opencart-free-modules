<?php
/**
 * Admin model for MCP Server database tables and audit log management (OpenCart 3).
 */
class ModelExtensionModuleMcpserver extends Model {
	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "mcp_rate_limit` (
			`ip_hash` VARCHAR(64) NOT NULL,
			`window_start` INT(11) NOT NULL,
			`hits` INT(11) NOT NULL DEFAULT 1,
			PRIMARY KEY (`ip_hash`, `window_start`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "mcp_audit_log` (
			`log_id` INT(11) NOT NULL AUTO_INCREMENT,
			`tool_name` VARCHAR(64) NOT NULL,
			`ip` VARCHAR(45) NOT NULL,
			`status_code` INT(11) NOT NULL DEFAULT 200,
			`request_summary` VARCHAR(255) NOT NULL DEFAULT '',
			`created_at` DATETIME NOT NULL,
			PRIMARY KEY (`log_id`),
			KEY `idx_created_at` (`created_at`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall() {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "mcp_rate_limit`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "mcp_audit_log`");
	}

	public function getLogs($limit = 50) {
		$limit = max(1, min(200, (int)$limit));

		$query = $this->db->query("SELECT `log_id`, `tool_name`, `ip`, `status_code`, `request_summary`, `created_at` FROM `" . DB_PREFIX . "mcp_audit_log` ORDER BY `log_id` DESC LIMIT " . $limit);

		return $query->rows;
	}

	public function getTotalLogs() {
		$query = $this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "mcp_audit_log`");

		return (int)$query->row['total'];
	}

	public function clearLogs() {
		$this->db->query("TRUNCATE TABLE `" . DB_PREFIX . "mcp_audit_log`");
	}
}

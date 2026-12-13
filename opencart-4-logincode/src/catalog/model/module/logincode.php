<?php
namespace Opencart\Catalog\Model\Extension\Logincode\Module;
/**
 * Passwordless Login Code: stores code requests (only a hash of each code) and counts them for the limits.
 */
class Logincode extends \Opencart\System\Engine\Model {
	/**
	 * Every request is stored, also for emails without an account, so the limits behave the same for both
	 * and nobody can find out which emails have accounts.
	 */
	public function addRequest(int $customer_id, string $email, string $code, string $ip, int $minutes): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "logincode` SET `customer_id` = '" . (int)$customer_id . "', `email` = '" . $this->db->escape(oc_strtolower($email)) . "', `code` = '" . $this->db->escape($code !== '' ? password_hash($code, PASSWORD_DEFAULT) : '') . "', `ip` = '" . $this->db->escape($ip) . "', `attempts` = '0', `status` = '" . ($customer_id ? 'sent' : 'unknown') . "', `date_added` = NOW(), `date_expire` = DATE_ADD(NOW(), INTERVAL " . (int)$minutes . " MINUTE)");

		return $this->db->getLastId();
	}

	public function setStatus(int $request_id, string $status): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "logincode` SET `status` = '" . $this->db->escape($status) . "' WHERE `request_id` = '" . (int)$request_id . "'");
	}

	public function getTotalByEmail(string $email, int $minutes): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "logincode` WHERE `email` = '" . $this->db->escape(oc_strtolower($email)) . "' AND `date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$minutes . " MINUTE)")->row['total'];
	}

	public function getTotalByIp(string $ip, int $minutes): int {
		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "logincode` WHERE `ip` = '" . $this->db->escape($ip) . "' AND `date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$minutes . " MINUTE)")->row['total'];
	}

	/**
	 * The newest request for this email that can still be used.
	 */
	public function getActive(string $email): array {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "logincode` WHERE `email` = '" . $this->db->escape(oc_strtolower($email)) . "' AND `status` = 'sent' AND `date_expire` > NOW() ORDER BY `request_id` DESC LIMIT 1")->row;
	}

	public function addAttempt(int $request_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "logincode` SET `attempts` = `attempts` + 1 WHERE `request_id` = '" . (int)$request_id . "'");
	}

	/**
	 * A new code replaces older ones: only the newest code in the inbox works.
	 */
	public function expireOthers(string $email, int $request_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "logincode` SET `status` = 'replaced' WHERE `email` = '" . $this->db->escape(oc_strtolower($email)) . "' AND `status` = 'sent' AND `request_id` != '" . (int)$request_id . "'");
	}

	public function setUsed(int $request_id): void {
		$this->db->query("UPDATE `" . DB_PREFIX . "logincode` SET `status` = 'used', `date_used` = NOW() WHERE `request_id` = '" . (int)$request_id . "'");
	}

	public function deleteOld(): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "logincode` WHERE `date_added` < DATE_SUB(NOW(), INTERVAL 30 DAY)");
	}
}

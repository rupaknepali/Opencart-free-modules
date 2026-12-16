<?php
namespace Opencart\Catalog\Model\Extension\Loginguard\Module;
/**
 * Login Attempt Limiter: failed attempts, lockouts and the alert email.
 *
 * The same tables hold admin and customer attempts; the `area` column tells them apart.
 */
class Loginguard extends \Opencart\System\Engine\Model {
	/**
	 * The visitor's IP from the source chosen in the settings. Only trust a header that your own proxy sets:
	 * anyone can send X-Forwarded-For, and a faked header would let an attacker rotate IPs freely.
	 */
	public function getIp(string $source): string {
		$server = $this->request->server;

		$ip = '';

		if ($source == 'cloudflare' && !empty($server['HTTP_CF_CONNECTING_IP'])) {
			$ip = trim((string)$server['HTTP_CF_CONNECTING_IP']);
		} elseif ($source == 'forwarded' && !empty($server['HTTP_X_FORWARDED_FOR'])) {
			// Your proxy appends the address it saw, so the last entry is the one you can trust.
			$list = explode(',', (string)$server['HTTP_X_FORWARDED_FOR']);
			$ip = trim((string)end($list));
		}

		if ($ip === '' || filter_var($ip, FILTER_VALIDATE_IP) === false) {
			$ip = (string)($server['REMOTE_ADDR'] ?? '');
		}

		return $ip;
	}

	/**
	 * Whitelist lines are single IPs or IPv4 CIDR ranges such as 203.0.113.0/24.
	 */
	public function isWhitelisted(string $ip, string $whitelist): bool {
		foreach (preg_split('/[\s,]+/', $whitelist, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			if ($entry === $ip) {
				return true;
			}

			if (str_contains($entry, '/') && filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
				[$subnet, $bits] = explode('/', $entry, 2);

				$bits = (int)$bits;

				if (filter_var($subnet, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) && $bits >= 0 && $bits <= 32) {
					$mask = $bits ? (-1 << (32 - $bits)) & 0xFFFFFFFF : 0;

					if ((ip2long($ip) & $mask) === (ip2long($subnet) & $mask)) {
						return true;
					}
				}
			}
		}

		return false;
	}

	public function getLock(string $area, string $ip): array {
		return $this->db->query("SELECT *, TIMESTAMPDIFF(SECOND, NOW(), `date_until`) AS `seconds` FROM `" . DB_PREFIX . "loginguard_lock` WHERE `area` = '" . $this->db->escape($area) . "' AND `ip` = '" . $this->db->escape($ip) . "' AND `date_until` > NOW() ORDER BY `date_until` DESC LIMIT 1")->row;
	}

	/**
	 * Records a failed attempt. Returns the number of failures from this IP inside the window.
	 */
	public function addAttempt(string $area, string $ip, string $username, int $window): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "loginguard_attempt` SET `area` = '" . $this->db->escape($area) . "', `ip` = '" . $this->db->escape($ip) . "', `username` = '" . $this->db->escape(mb_substr($username, 0, 96)) . "', `date_added` = NOW()");

		// Keep a week of history.
		if (mt_rand(1, 20) == 1) {
			$this->db->query("DELETE FROM `" . DB_PREFIX . "loginguard_attempt` WHERE `date_added` < DATE_SUB(NOW(), INTERVAL 7 DAY)");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "loginguard_lock` WHERE `date_until` < DATE_SUB(NOW(), INTERVAL 7 DAY)");
		}

		return (int)$this->db->query("SELECT COUNT(*) AS `total` FROM `" . DB_PREFIX . "loginguard_attempt` WHERE `area` = '" . $this->db->escape($area) . "' AND `ip` = '" . $this->db->escape($ip) . "' AND `date_added` > DATE_SUB(NOW(), INTERVAL " . (int)$window . " MINUTE)")->row['total'];
	}

	public function addLock(string $area, string $ip, string $username, int $attempts, int $minutes): void {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "loginguard_lock` SET `area` = '" . $this->db->escape($area) . "', `ip` = '" . $this->db->escape($ip) . "', `username` = '" . $this->db->escape(mb_substr($username, 0, 96)) . "', `attempts` = '" . (int)$attempts . "', `date_until` = DATE_ADD(NOW(), INTERVAL " . (int)$minutes . " MINUTE), `date_added` = NOW()");

		// Start counting again after the lock ends.
		$this->clearAttempts($area, $ip);
	}

	public function clearAttempts(string $area, string $ip): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "loginguard_attempt` WHERE `area` = '" . $this->db->escape($area) . "' AND `ip` = '" . $this->db->escape($ip) . "'");
	}

	/**
	 * Emails the store owner about a new lock. A mail problem must never break the login page.
	 */
	public function sendAlert(array $lock, string $subject, string $html): void {
		$to = trim((string)$this->config->get('module_loginguard_alert_email'));

		if ($to === '') {
			$to = (string)$this->config->get('config_email');
		}

		if (!$to || !$this->config->get('config_mail_engine')) {
			return;
		}

		$mail_option = [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		];

		try {
			$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
			$mail->setTo($to);
			$mail->setFrom($this->config->get('config_email'));
			$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
			$mail->setSubject($subject);
			$mail->setHtml($html);
			$mail->send();
		} catch (\Exception $e) {
			$this->log->write('Login Attempt Limiter: ' . $e->getMessage());
		}
	}
}

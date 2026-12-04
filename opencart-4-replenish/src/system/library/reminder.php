<?php
namespace Opencart\System\Library\Extension\Replenish;
/**
 * Replenishment Reminders engine, shared by the admin (preview, "send now") and the
 * storefront (daily OpenCart cron job, reorder and unsubscribe links).
 *
 * Tables: replenish_product (product_id, days), replenish_log (one row per order line
 * that got a reminder) and replenish_optout (emails that unsubscribed).
 */
class Reminder {
	public const DEFAULTS = [
		'status'  => 0,
		'consent' => 'newsletter',
		'window'  => 14,
		'limit'   => 50,
		'subject' => 'Running low on {product}?',
		'body'    => "Hi {firstname},\n\nIt has been {days} days since you ordered {product} from {store}, so you may be running low.\n\nReorder in one click with the button below. We will put the same item and options in your cart.",
		'button'  => 'Reorder {product}'
	];

	private \Opencart\System\Engine\Registry $registry;
	private object $db;
	private object $config;

	public function __construct(\Opencart\System\Engine\Registry $registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
	}

	/**
	 * A setting, falling back to the default when it was never saved.
	 */
	public function get(string $key): mixed {
		$query = $this->db->query("SELECT `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_replenish' AND `key` = '" . $this->db->escape('module_replenish_' . $key) . "'");

		if (!$query->num_rows) {
			return self::DEFAULTS[$key] ?? '';
		}

		return $query->row['serialized'] ? json_decode($query->row['value'], true) : $query->row['value'];
	}

	public function install(): void {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "replenish_product` (`product_id` INT(11) NOT NULL, `days` INT(11) NOT NULL, PRIMARY KEY (`product_id`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "replenish_log` (`log_id` INT(11) NOT NULL AUTO_INCREMENT, `order_id` INT(11) NOT NULL, `product_id` INT(11) NOT NULL, `email` VARCHAR(96) NOT NULL, `status` VARCHAR(16) NOT NULL, `clicked` TINYINT(1) NOT NULL DEFAULT '0', `date_added` DATETIME NOT NULL, PRIMARY KEY (`log_id`), UNIQUE KEY `order_product` (`order_id`, `product_id`), KEY `email` (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "replenish_optout` (`email` VARCHAR(96) NOT NULL, `date_added` DATETIME NOT NULL, PRIMARY KEY (`email`)) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci");
	}

	public function uninstall(): void {
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "replenish_product`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "replenish_log`");
		$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "replenish_optout`");
	}

	/**
	 * Order lines that are due for a reminder today.
	 *
	 * A line is due when the order is complete, its product has a reorder interval, the interval
	 * ended in the last "window" days, no reminder was sent for it, the email did not unsubscribe
	 * and the same email has not ordered the same product again since.
	 */
	public function due(int $limit = 0): array {
		$complete = array_map('intval', (array)$this->config->get('config_complete_status'));
		$active = array_unique(array_merge($complete, array_map('intval', (array)$this->config->get('config_processing_status'))));

		if (!$complete) {
			return [];
		}

		$window = max(1, (int)$this->get('window'));

		$sql = "SELECT o.`order_id`, o.`customer_id`, o.`firstname`, o.`email`, o.`store_id`, o.`store_name`, o.`language_id`, o.`date_added`, op.`order_product_id`, op.`product_id`, op.`name`, op.`quantity`, rp.`days`
			FROM `" . DB_PREFIX . "order_product` op
			JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = op.`order_id`)
			JOIN `" . DB_PREFIX . "replenish_product` rp ON (rp.`product_id` = op.`product_id`)
			WHERE o.`order_status_id` IN (" . implode(',', $complete) . ")
			AND o.`email` != ''
			AND o.`date_added` <= DATE_SUB(NOW(), INTERVAL rp.`days` DAY)
			AND o.`date_added` > DATE_SUB(NOW(), INTERVAL (rp.`days` + " . $window . ") DAY)
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "replenish_log` l WHERE l.`order_id` = o.`order_id` AND l.`product_id` = op.`product_id`)
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "replenish_optout` x WHERE x.`email` = o.`email`)
			AND NOT EXISTS (SELECT 1 FROM `" . DB_PREFIX . "order` o2 JOIN `" . DB_PREFIX . "order_product` op2 ON (op2.`order_id` = o2.`order_id`) WHERE o2.`email` = o.`email` AND op2.`product_id` = op.`product_id` AND o2.`date_added` > o.`date_added` AND o2.`order_status_id` IN (" . implode(',', $active) . "))";

		if ($this->get('consent') != 'all') {
			$sql .= " AND EXISTS (SELECT 1 FROM `" . DB_PREFIX . "customer` c WHERE c.`email` = o.`email` AND c.`newsletter` = '1' AND c.`status` = '1')";
		}

		$sql .= " ORDER BY o.`date_added` ASC";

		if ($limit > 0) {
			$sql .= " LIMIT " . (int)$limit;
		}

		$rows = $this->db->query($sql)->rows;

		// One reminder per email and product, even if several old orders are due at once.
		$seen = [];

		foreach ($rows as $index => $row) {
			$key = strtolower($row['email']) . '|' . $row['product_id'];

			if (isset($seen[$key])) {
				unset($rows[$index]);
			}

			$seen[$key] = true;
		}

		return array_values($rows);
	}

	/**
	 * Sends the reminders that are due. Returns ['sent' => n, 'failed' => n].
	 */
	public function run(): array {
		$result = ['sent' => 0, 'failed' => 0];

		if (!$this->get('status') || !$this->config->get('config_mail_engine')) {
			return $result;
		}

		// Core's SMTP library sends "EHLO " . getenv('SERVER_NAME'), which is empty when cron.php runs
		// from the command line. RFC 5321 requires a domain there and strict mail servers refuse it. Use the store host.
		if ((string)getenv('SERVER_NAME') === '') {
			$url = defined('HTTP_SERVER') ? HTTP_SERVER : (string)$this->config->get('config_url');

			putenv('SERVER_NAME=' . (parse_url($url, PHP_URL_HOST) ?: 'localhost'));
		}

		foreach ($this->due(max(1, (int)$this->get('limit'))) as $row) {
			$status = 'sent';

			try {
				$this->send($row);

				$result['sent']++;
			} catch (\Throwable $e) {
				$status = 'failed';

				$this->registry->get('log')->write('Replenishment Reminders: order ' . (int)$row['order_id'] . ': ' . $e->getMessage());

				$result['failed']++;
			}

			// Logged either way, so a bad address is not retried every day.
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "replenish_log` SET `order_id` = '" . (int)$row['order_id'] . "', `product_id` = '" . (int)$row['product_id'] . "', `email` = '" . $this->db->escape($row['email']) . "', `status` = '" . $this->db->escape($status) . "', `date_added` = NOW()");
		}

		return $result;
	}

	/**
	 * Builds the email for one order line: ['subject' => ..., 'html' => ..., 'text' => ...].
	 */
	public function compose(array $row): array {
		$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		$replace = [
			'{firstname}' => html_entity_decode($row['firstname'], ENT_QUOTES, 'UTF-8'),
			'{product}'   => html_entity_decode($row['name'], ENT_QUOTES, 'UTF-8'),
			'{days}'      => (int)$row['days'],
			'{store}'     => $store
		];

		$text = fn(string $key): string => strtr(html_entity_decode((string)$this->get($key), ENT_QUOTES, 'UTF-8'), $replace);

		$reorder = $this->link('reorder', $row);
		$unsubscribe = $this->link('unsubscribe', $row);

		$paragraphs = '';

		foreach (preg_split('/\R{2,}/', trim($text('body'))) as $paragraph) {
			$paragraphs .= '<p style="margin:0 0 16px;line-height:1.5">' . nl2br(htmlspecialchars($paragraph, ENT_QUOTES, 'UTF-8')) . '</p>';
		}

		$e = fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

		$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#212529">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;padding:28px">'
			. '<tr><td><h1 style="font-size:20px;margin:0 0 18px">' . $e($store) . '</h1>' . $paragraphs
			. '<p style="margin:24px 0"><a href="' . $e($reorder) . '" style="background:#1e5bd8;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:6px;display:inline-block;font-weight:bold">' . $e($text('button')) . '</a></p>'
			. '<p style="margin:24px 0 0;font-size:12px;color:#6c757d;line-height:1.5">You get this email because you ordered from ' . $e($store) . '. <a href="' . $e($unsubscribe) . '" style="color:#6c757d">Stop reorder reminders</a>.</p>'
			. '</td></tr></table></td></tr></table></body></html>';

		return [
			'subject'     => $text('subject'),
			'html'        => $html,
			'text'        => trim($text('body')) . "\n\n" . $text('button') . ': ' . $reorder . "\n\nStop reorder reminders: " . $unsubscribe,
			'reorder'     => $reorder,
			'unsubscribe' => $unsubscribe
		];
	}

	private function send(array $row): void {
		$email = $this->compose($row);

		$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		]);

		$mail->setTo($row['email']);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
		$mail->setSubject($email['subject']);
		$mail->setHtml($email['html']);
		$mail->setText($email['text']);
		$mail->send();
	}

	/**
	 * Signed storefront link. The token proves the link came from a reminder for this
	 * order line and email, so nobody can reorder or unsubscribe someone else.
	 */
	public function link(string $action, array $row): string {
		$base = defined('HTTP_CATALOG') ? HTTP_CATALOG : (string)$this->config->get('config_url');

		$query = [
			'route'      => 'extension/replenish/module/replenish.' . $action,
			'order_id'   => (int)$row['order_id'],
			'product_id' => (int)$row['product_id'],
			'email'      => $row['email'],
			'token'      => $this->token((int)$row['order_id'], (int)$row['product_id'], $row['email'])
		];

		return rtrim($base, '/') . '/index.php?' . http_build_query($query);
	}

	public function token(int $order_id, int $product_id, string $email): string {
		return substr(hash_hmac('sha256', $order_id . '|' . $product_id . '|' . strtolower($email), $this->key()), 0, 32);
	}

	/**
	 * A random secret, created once and kept in the settings.
	 */
	private function key(): string {
		$key = (string)$this->get('secret');

		if ($key === '') {
			$key = bin2hex(random_bytes(32));

			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_replenish' AND `key` = 'module_replenish_secret'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'module_replenish', `key` = 'module_replenish_secret', `value` = '" . $this->db->escape($key) . "', `serialized` = '0'");
		}

		return $key;
	}
}

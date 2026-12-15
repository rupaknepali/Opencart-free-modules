<?php
namespace Opencart\Extension\Birthdaycoupon\System\Library;
/**
 * Birthday Coupons: finds the customers whose birthday is due, creates a one-use coupon for each one and
 * emails it. The admin (Run now, test email, upcoming list) and the storefront (cron URL, run on a store
 * visit) both use this class, so they always do the same thing.
 */
class Birthdaycoupon {
	private object $db;
	private object $config;
	private object $currency;
	private object $language;
	private array $setting;
	private string $url;

	/**
	 * @param array  $setting the module_birthdaycoupon_* settings
	 * @param string $url     the storefront URL for the "Shop now" button
	 */
	public function __construct(\Opencart\System\Engine\Registry $registry, array $setting, string $url) {
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
		$this->currency = $registry->get('currency');
		$this->language = $registry->get('language');
		$this->setting = $setting;
		$this->url = $url;
	}

	private function get(string $key): mixed {
		return $this->setting['module_birthdaycoupon_' . $key] ?? '';
	}

	/**
	 * A date custom field holds YYYY-MM-DD. Returns [year, month, day] or null.
	 */
	public function parseDate(string $value): ?array {
		if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', trim($value), $match) || !checkdate((int)$match[2], (int)$match[3], (int)$match[1])) {
			return null;
		}

		return [(int)$match[1], (int)$match[2], (int)$match[3]];
	}

	/**
	 * The day a birthday falls on in a given year. 29 February becomes 28 February in other years.
	 */
	public function occurrence(int $month, int $day, int $year): string {
		if ($month == 2 && $day == 29 && !checkdate(2, 29, $year)) {
			$day = 28;
		}

		return sprintf('%04d-%02d-%02d', $year, $month, $day);
	}

	private function getBirthday(array $customer): ?array {
		$values = json_decode((string)$customer['custom_field'], true);

		$field = (int)$this->get('field');

		if (!is_array($values) || !isset($values[$field]) || !is_string($values[$field])) {
			return null;
		}

		return $this->parseDate($values[$field]);
	}

	/**
	 * Active customers whose saved custom fields match a LIKE pattern, after the consent and group filters.
	 */
	private function getCustomers(string $like): array {
		$sql = "SELECT `customer_id`, `customer_group_id`, `language_id`, `firstname`, `lastname`, `email`, `custom_field` FROM `" . DB_PREFIX . "customer` WHERE `status` = '1' AND `custom_field` LIKE '" . $this->db->escape($like) . "'";

		if ($this->get('newsletter')) {
			$sql .= " AND `newsletter` = '1'";
		}

		$groups = array_filter(array_map('intval', (array)$this->get('customer_group')));

		if ($groups) {
			$sql .= " AND `customer_group_id` IN (" . implode(',', $groups) . ")";
		}

		return $this->db->query($sql)->rows;
	}

	public function isSent(int $customer_id, int $year): bool {
		return (bool)$this->db->query("SELECT `log_id` FROM `" . DB_PREFIX . "birthdaycoupon_log` WHERE `customer_id` = '" . (int)$customer_id . "' AND `year` = '" . (int)$year . "'")->num_rows;
	}

	/**
	 * Customers who should get their coupon today and have not had this year's one yet.
	 * The days before the birthday count from today. Two earlier days are checked too, so a missed cron
	 * run or a day without store visits is caught up on the next run.
	 */
	public function getDue(string $today): array {
		$field = (int)$this->get('field');

		if (!$field) {
			return [];
		}

		$before = (int)$this->get('before');

		$due = [];

		for ($back = 2; $back >= 0; $back--) {
			$date = date('Y-m-d', strtotime($today . ' ' . sprintf('%+d', $before - $back) . ' days'));

			[$year, $month, $day] = array_map('intval', explode('-', $date));

			$days = [sprintf('%02d-%02d', $month, $day)];

			// In a year without 29 February, those birthdays are on the 28th.
			if ($month == 2 && $day == 28 && !checkdate(2, 29, $year)) {
				$days[] = '02-29';
			}

			foreach ($days as $month_day) {
				// Custom fields are saved as JSON, for example {"7":"1990-12-07"}.
				foreach ($this->getCustomers('%"' . $field . '":"____-' . $month_day . '"%') as $customer) {
					$birthday = $this->getBirthday($customer);

					if (!$birthday || $this->occurrence($birthday[1], $birthday[2], $year) != $date || $this->isSent((int)$customer['customer_id'], $year)) {
						continue;
					}

					$due[$customer['customer_id']] = $customer + ['birthday' => $date, 'year' => $year];
				}
			}
		}

		return array_values($due);
	}

	/**
	 * Birthdays in the next $days days, for the admin page. Uses the same filters as the sending.
	 */
	public function getUpcoming(string $today, int $days = 30): array {
		$field = (int)$this->get('field');

		if (!$field) {
			return [];
		}

		$upcoming = [];

		foreach ($this->getCustomers('%"' . $field . '":"%') as $customer) {
			$birthday = $this->getBirthday($customer);

			if (!$birthday) {
				continue;
			}

			$year = (int)substr($today, 0, 4);

			$date = $this->occurrence($birthday[1], $birthday[2], $year);

			if ($date < $today) {
				$year++;

				$date = $this->occurrence($birthday[1], $birthday[2], $year);
			}

			$in = (int)round((strtotime($date) - strtotime($today)) / 86400);

			if ($in <= $days) {
				$upcoming[] = $customer + ['birthday' => $date, 'year' => $year, 'in' => $in, 'sent' => $this->isSent((int)$customer['customer_id'], $year)];
			}
		}

		usort($upcoming, fn(array $a, array $b): int => strcmp($a['birthday'], $b['birthday']));

		return $upcoming;
	}

	/**
	 * Counts for the admin page: customers with a valid birthday saved, and how many of them pass the filters.
	 */
	public function getTotals(): array {
		$field = (int)$this->get('field');

		if (!$field) {
			return ['saved' => 0, 'eligible' => 0];
		}

		$saved = 0;

		foreach ($this->db->query("SELECT `custom_field` FROM `" . DB_PREFIX . "customer` WHERE `custom_field` LIKE '" . $this->db->escape('%"' . $field . '":"%') . "'")->rows as $customer) {
			if ($this->getBirthday($customer)) {
				$saved++;
			}
		}

		$eligible = 0;

		foreach ($this->getCustomers('%"' . $field . '":"%') as $customer) {
			if ($this->getBirthday($customer)) {
				$eligible++;
			}
		}

		return ['saved' => $saved, 'eligible' => $eligible];
	}

	/**
	 * Sends the coupons that are due. At most $limit per run, so one store visit never waits for hundreds
	 * of emails; the rest stay due and go out on the next run.
	 */
	public function run(string $today, int $limit = 25): array {
		$result = ['sent' => 0, 'failed' => 0, 'errors' => []];

		foreach (array_slice($this->getDue($today), 0, $limit) as $customer) {
			$send = $this->send($customer, $today);

			if ($send === null) {
				continue;
			}

			if ($send['success']) {
				$result['sent']++;
			} else {
				$result['failed']++;
				$result['errors'][] = $customer['email'] . ': ' . $send['error'];
			}
		}

		return $result;
	}

	/**
	 * Claims this year's row first, so two runs at the same moment can never send twice, then creates the
	 * coupon and emails it. Returns null when another run already claimed it.
	 */
	public function send(array $customer, string $today): ?array {
		$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "birthdaycoupon_log` SET `customer_id` = '" . (int)$customer['customer_id'] . "', `year` = '" . (int)$customer['year'] . "', `birthday` = '" . $this->db->escape($customer['birthday']) . "', `email` = '" . $this->db->escape($customer['email']) . "', `coupon_id` = '0', `code` = '', `success` = '0', `error` = '', `date_added` = NOW()");

		if (!$this->db->countAffected()) {
			return null;
		}

		$log_id = $this->db->getLastId();

		$code = $this->createCode();

		$days = max(1, (int)$this->get('days'));

		$expires = date('Y-m-d', strtotime($today . ' +' . $days . ' days'));

		$name = 'Birthday ' . (int)$customer['year'] . ': ' . html_entity_decode($customer['firstname'] . ' ' . $customer['lastname'], ENT_QUOTES, 'UTF-8');

		// OpenCart stops accepting a coupon at the start of its end date, so the end date is the day after
		// the last day the customer was told about. One use in total, logged-in customers only.
		$this->db->query("INSERT INTO `" . DB_PREFIX . "coupon` SET `name` = '" . $this->db->escape(mb_substr($name, 0, 128)) . "', `code` = '" . $this->db->escape($code) . "', `type` = '" . ($this->get('type') == 'F' ? 'F' : 'P') . "', `discount` = '" . (float)$this->get('discount') . "', `logged` = '1', `shipping` = '" . (int)(bool)$this->get('shipping') . "', `total` = '" . (float)$this->get('total') . "', `date_start` = '" . $this->db->escape($today) . "', `date_end` = '" . $this->db->escape(date('Y-m-d', strtotime($expires . ' +1 day'))) . "', `uses_total` = '1', `uses_customer` = '1', `status` = '1', `date_added` = NOW()");

		$coupon_id = $this->db->getLastId();

		$success = true;
		$error = '';

		try {
			[$subject, $html, $text] = $this->compose($customer, $code, $expires);

			$this->mail($customer['email'], $subject, $html, $text);
		} catch (\Throwable $e) {
			// For example a mail server error: note it and go on with the next customer.
			$success = false;
			$error = $e->getMessage();
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "birthdaycoupon_log` SET `coupon_id` = '" . (int)$coupon_id . "', `code` = '" . $this->db->escape($code) . "', `success` = '" . (int)$success . "', `error` = '" . $this->db->escape(mb_substr($error, 0, 255)) . "' WHERE `log_id` = '" . (int)$log_id . "'");

		return ['success' => $success, 'error' => $error, 'code' => $code];
	}

	private function createCode(): string {
		$chars = 'ABCDEFGHJKLMNPQRSTUVWXYZ23456789';

		$prefix = strtoupper(preg_replace('/[^A-Za-z0-9-]/', '', (string)$this->get('prefix')));

		do {
			$code = $prefix;

			for ($i = 0; $i < 8; $i++) {
				$code .= $chars[random_int(0, strlen($chars) - 1)];
			}
		} while ($this->db->query("SELECT `coupon_id` FROM `" . DB_PREFIX . "coupon` WHERE `code` = '" . $this->db->escape($code) . "'")->num_rows);

		return $code;
	}

	/**
	 * Builds [subject, html, text] in the customer's language, or the first language that has a text.
	 */
	public function compose(array $customer, string $code, string $expires): array {
		$texts = (array)$this->get('mail');

		$text = $texts[$customer['language_id'] ?? 0] ?? [];

		if (empty($text['subject'])) {
			foreach ($texts as $text) {
				if (!empty($text['subject'])) {
					break;
				}
			}
		}

		if (!is_array($text) || empty($text['subject'])) {
			throw new \Exception('No email text is saved.');
		}

		if ($this->get('type') == 'F') {
			$discount = $this->currency->format((float)$this->get('discount'), (string)$this->config->get('config_currency'));
		} else {
			$discount = rtrim(rtrim(number_format((float)$this->get('discount'), 2, '.', ''), '0'), '.') . '%';
		}

		$values = [
			'{firstname}' => html_entity_decode((string)$customer['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'  => html_entity_decode((string)$customer['lastname'], ENT_QUOTES, 'UTF-8'),
			'{code}'      => $code,
			'{discount}'  => $discount,
			'{expires}'   => date((string)$this->language->get('date_format_short'), strtotime($expires)),
			'{store}'     => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8')
		];

		$e = fn(string $value): string => htmlspecialchars($value, ENT_QUOTES, 'UTF-8');

		$html_values = array_map($e, $values);

		$html_values['{code}'] = '<span style="display:inline-block;padding:10px 18px;border:2px dashed #f6821f;border-radius:6px;font:bold 22px/1.2 Consolas,Menlo,monospace;letter-spacing:2px;color:#222;">' . $e($code) . '</span>';

		$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#222;max-width:560px;">';
		$html .= '<p>' . nl2br(strtr($e((string)$text['message']), $html_values)) . '</p>';

		if (!empty($text['button'])) {
			$html .= '<p style="margin-top:24px;"><a href="' . $e($this->url) . '" style="display:inline-block;background:#f6821f;color:#ffffff;padding:11px 22px;border-radius:5px;text-decoration:none;font-weight:bold;">' . $e((string)$text['button']) . '</a></p>';
		}

		$html .= '</div>';

		return [strtr((string)$text['subject'], $values), $html, strtr((string)$text['message'], $values) . "\n\n" . $this->url];
	}

	public function mail(string $to, string $subject, string $html, string $text): void {
		if (!$this->config->get('config_mail_engine')) {
			throw new \Exception('Mail is switched off in System > Settings > Mail.');
		}

		$option = [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		];

		$mail = new \Opencart\System\Library\Mail((string)$this->config->get('config_mail_engine'), $option);
		$mail->setTo($to);
		$mail->setFrom((string)$this->config->get('config_email'));
		$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
		$mail->setSubject($subject);
		$mail->setHtml($html);
		$mail->setText($text);
		$mail->send();
	}

	/**
	 * The customer a birthday code was made for, or 0 when the code is not a birthday code.
	 */
	public function getOwner(string $code): int {
		return (int)($this->db->query("SELECT `customer_id` FROM `" . DB_PREFIX . "birthdaycoupon_log` WHERE `code` = '" . $this->db->escape($code) . "' AND `code` != ''")->row['customer_id'] ?? 0);
	}
}

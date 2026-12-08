<?php
namespace Primemember;
/**
 * Prime Membership engine for OpenCart 3.0.x, shared by the admin and the storefront.
 * Plain PHP 7.3+ (no typed properties, match or arrow functions), ported from the OpenCart 4 build.
 *
 * Tables:
 * - primemember_plan     membership plans (1 month, 3 months, 1 year ...), each sold as a product
 * - primemember_member   one row per customer: plan, start, end, status
 * - primemember_history  activations, renewals, expiries and notifications
 * - primemember_contact  the messaging app (WhatsApp / Viber) and phone number a customer chose
 */
class Membership {
	public const EVENTS = ['activated', 'renewed', 'reminder', 'expired'];

	public const DEFAULTS = [
		'status'               => 0,
		'customer_group_id'    => 0,
		'activate_status'      => [],
		'revoke_status'        => [],
		'reminder_days'        => 7,
		'bonus_points'         => 0,
		'renew_points'         => 0,
		'benefits'             => "Free shipping on orders over \$50\n10% off every product\nExclusive member-only coupons",
		'rules'                => [],
		'product_badge'        => 1,
		'cart_teaser'          => 1,
		'payment_mode'         => '',
		'payment_codes'        => [],
		'coupons'              => [],
		'channels'             => [],
		'country_code'         => '',
		'whatsapp_provider'    => 'meta',
		'viber_provider'       => 'vonage',
		'meta_phone_id'        => '',
		'meta_token'           => '',
		'meta_template'        => '',
		'meta_language'        => 'en_US',
		'twilio_sid'           => '',
		'twilio_token'         => '',
		'twilio_from'          => '',
		'vonage_key'           => '',
		'vonage_secret'        => '',
		'vonage_whatsapp_from' => '',
		'vonage_viber_from'    => '',
		'webhook_url'          => '',
		'webhook_secret'       => '',
		'order_message'        => 0,
		'order_template'       => "Hi {firstname}, your order #{order_id} at {store} is now: {status}.{comment}",
		'tpl_activated_status'  => 1,
		'tpl_activated_subject' => 'Welcome to Prime, {firstname}!',
		'tpl_activated_message' => "Hi {firstname},\n\nYour {plan} membership at {store} is active until {date_end}.\n\nYour benefits:\n{benefits}",
		'tpl_renewed_status'    => 1,
		'tpl_renewed_subject'   => 'Your Prime membership is renewed',
		'tpl_renewed_message'   => "Hi {firstname},\n\nThanks for renewing! Your Prime membership at {store} now runs until {date_end}.\n\nYour benefits:\n{benefits}",
		'tpl_reminder_status'   => 1,
		'tpl_reminder_subject'  => 'Your Prime membership ends in {days_left} days',
		'tpl_reminder_message'  => "Hi {firstname},\n\nYour Prime membership at {store} ends on {date_end}. Renew now to keep your benefits:\n{benefits}\n\nRenew here: {link}",
		'tpl_expired_status'    => 1,
		'tpl_expired_subject'   => 'Your Prime membership has ended',
		'tpl_expired_message'   => "Hi {firstname},\n\nYour Prime membership at {store} ended on {date_end}, so your member benefits are paused.\n\nRenew any time to switch them back on: {link}"
	];

	private $registry;
	private $db;
	private $config;
	private $settings = null;
	private static $active = array();

	public function __construct($registry) {
		$this->registry = $registry;
		$this->db = $registry->get('db');
		$this->config = $registry->get('config');
	}

	/**
	 * A setting, read from the database so a fresh install gets the defaults
	 * (Config::get() returns '' for keys that were never saved).
	 */
	public function get($key) {
		if ($this->settings === null) {
			$this->settings = [];

			$query = $this->db->query("SELECT `key`, `value`, `serialized` FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_primemember'");

			foreach ($query->rows as $row) {
				$this->settings[substr($row['key'], strlen('module_primemember_'))] = $row['serialized'] ? json_decode($row['value'], true) : $row['value'];
			}
		}

		return array_key_exists($key, $this->settings) ? $this->settings[$key] : (self::DEFAULTS[$key] ?? '');
	}

	/**
	 * Settings are saved HTML-encoded (request data is encoded); texts are used as plain text.
	 */
	public function text($key) {
		// Textareas submit Windows line breaks: keep messages to plain \n.
		return str_replace("\r\n", "\n", html_entity_decode((string)$this->get($key), ENT_QUOTES, 'UTF-8'));
	}

	public function enabled() {
		return (bool)$this->get('status');
	}

	// ------------------------------------------------------------------ plans

	public function plans(bool $active_only = false) {
		$sql = "SELECT * FROM `" . DB_PREFIX . "primemember_plan`";

		if ($active_only) {
			$sql .= " WHERE `status` = '1'";
		}

		return $this->db->query($sql . " ORDER BY `sort_order`, `price`")->rows;
	}

	public function plan($plan_id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "primemember_plan` WHERE `plan_id` = '" . $plan_id . "'")->row;
	}

	/**
	 * Product IDs that sell a plan, keyed by product_id.
	 */
	public function planProducts() {
		$products = [];

		foreach ($this->plans() as $plan) {
			if ($plan['product_id']) {
				$products[(int)$plan['product_id']] = $plan;
			}
		}

		return $products;
	}

	// ---------------------------------------------------------------- members

	public function member($customer_id) {
		return $this->db->query("SELECT m.*, p.`name` AS plan FROM `" . DB_PREFIX . "primemember_member` m LEFT JOIN `" . DB_PREFIX . "primemember_plan` p ON (p.`plan_id` = m.`plan_id`) WHERE m.`customer_id` = '" . $customer_id . "'")->row;
	}

	/**
	 * Benefits apply only while the extension is on, the status is active and the end date is in the future.
	 */
	public function isActive($customer_id) {
		if (!$customer_id || !$this->enabled()) {
			return false;
		}

		if (!isset(self::$active[$customer_id])) {
			self::$active[$customer_id] = (bool)$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "primemember_member` WHERE `customer_id` = '" . $customer_id . "' AND `status` = 'active' AND `date_end` > NOW()")->num_rows;
		}

		return self::$active[$customer_id];
	}

	/**
	 * Starts or extends a membership.
	 *
	 * An active member is extended from the current end date (renewal); anyone else starts today (activation).
	 * $days > 0 adds that many days instead of the plan's duration (used by the admin "Add member" form).
	 */
	public function activate($customer_id, $plan_id, $quantity = 1, $order_id = 0, $notify = true, $days = 0, $note = '') {
		$customer = $this->db->query("SELECT `customer_id`, `customer_group_id` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$customer_id . "'")->row;

		if (!$customer) {
			return [];
		}

		$plan = $this->plan($plan_id);

		if ($days > 0) {
			$interval = (int)$days . ' DAY';
		} elseif ($plan) {
			$unit = in_array($plan['unit'], ['day', 'month', 'year']) ? strtoupper($plan['unit']) : 'MONTH';
			$interval = max(1, (int)$plan['duration'] * max(1, $quantity)) . ' ' . $unit;
		} else {
			return [];
		}

		$member = $this->member($customer_id);
		$active = $member && $member['status'] == 'active' && strtotime($member['date_end']) > time();

		$base = $active ? "'" . $this->db->escape($member['date_end']) . "'" : 'NOW()';
		$date_end = $this->db->query("SELECT DATE_ADD(" . $base . ", INTERVAL " . $interval . ") AS date_end")->row['date_end'];

		$group_id = (int)$this->get('customer_group_id');

		if ($active) {
			$previous_group_id = (int)$member['previous_group_id'];
		} else {
			$previous_group_id = ($group_id && (int)$customer['customer_group_id'] == $group_id) ? (int)($member['previous_group_id'] ?? 0) : (int)$customer['customer_group_id'];
		}

		$this->db->query("INSERT INTO `" . DB_PREFIX . "primemember_member` SET `customer_id` = '" . $customer_id . "', `plan_id` = '" . $plan_id . "', `previous_group_id` = '" . $previous_group_id . "', `date_start` = NOW(), `date_end` = '" . $this->db->escape($date_end) . "', `status` = 'active', `reminded` = '0', `order_id` = '" . $order_id . "', `date_added` = NOW(), `date_modified` = NOW()
			ON DUPLICATE KEY UPDATE `plan_id` = VALUES(`plan_id`), `previous_group_id` = VALUES(`previous_group_id`), `date_start` = " . ($active ? '`date_start`' : 'NOW()') . ", `date_end` = VALUES(`date_end`), `status` = 'active', `reminded` = '0', `order_id` = VALUES(`order_id`), `date_modified` = NOW()");

		// Moving the member into the Prime customer group also switches on any core customer-group prices,
		// specials and discounts you set up for that group.
		if ($group_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `customer_group_id` = '" . $group_id . "' WHERE `customer_id` = '" . $customer_id . "'");
		}

		$event = $active ? 'renewed' : 'activated';

		$this->history($customer_id, $event, $order_id, $plan_id, $active ? $member['date_end'] : null, $date_end, $note);

		$points = (int)$this->get($active ? 'renew_points' : 'bonus_points');

		if ($points > 0) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "customer_reward` SET `customer_id` = '" . $customer_id . "', `order_id` = '" . $order_id . "', `description` = '" . $this->db->escape('Prime membership ' . ($active ? 'renewal' : 'welcome') . ' bonus') . "', `points` = '" . $points . "', `date_added` = NOW()");
		}

		self::$active[$customer_id] = true;

		if ($notify) {
			$this->notify($customer_id, $event);
		}

		return ['event' => $event, 'date_end' => $date_end];
	}

	/**
	 * Ends a membership: benefits pause and the customer goes back to their previous customer group.
	 */
	public function end($customer_id, $reason = 'expired', $notify = true) {
		$member = $this->member($customer_id);

		if (!$member || $member['status'] != 'active') {
			return false;
		}

		$status = $reason == 'cancelled' ? 'cancelled' : 'expired';

		// Claim the row first, so two requests at once can't send two "expired" messages.
		$this->db->query("UPDATE `" . DB_PREFIX . "primemember_member` SET `status` = '" . $status . "', `date_end` = IF(`date_end` > NOW(), NOW(), `date_end`), `date_modified` = NOW() WHERE `customer_id` = '" . $customer_id . "' AND `status` = 'active'");

		if (!$this->db->countAffected()) {
			return false;
		}

		$group_id = (int)$this->get('customer_group_id');
		$previous = (int)$member['previous_group_id'] ?: (int)$this->config->get('config_customer_group_id');

		if ($group_id && $previous && $previous != $group_id) {
			$this->db->query("UPDATE `" . DB_PREFIX . "customer` SET `customer_group_id` = '" . $previous . "' WHERE `customer_id` = '" . $customer_id . "' AND `customer_group_id` = '" . $group_id . "'");
		}

		$this->history($customer_id, $status, 0, (int)$member['plan_id'], $member['date_end'], null, '');

		self::$active[$customer_id] = false;

		if ($notify) {
			$this->notify($customer_id, 'expired');
		}

		return true;
	}

	/**
	 * Order reached an activation status: start or extend the membership for each plan product in it.
	 */
	public function activateOrder($order_id) {
		// Each order activates once, whatever happens to its status later.
		if ($this->db->query("SELECT 1 FROM `" . DB_PREFIX . "primemember_history` WHERE `order_id` = '" . $order_id . "' AND `event` IN ('activated', 'renewed')")->num_rows) {
			return 0;
		}

		$plans = $this->planProducts();

		if (!$plans) {
			return 0;
		}

		$order = $this->db->query("SELECT `order_id`, `customer_id`, `email` FROM `" . DB_PREFIX . "order` WHERE `order_id` = '" . $order_id . "'")->row;

		if (!$order) {
			return 0;
		}

		$customer_id = (int)$order['customer_id'];

		// A guest order can still be matched to the account with the same email.
		if (!$customer_id && $order['email'] !== '') {
			$customer_id = (int)($this->db->query("SELECT `customer_id` FROM `" . DB_PREFIX . "customer` WHERE LCASE(`email`) = '" . $this->db->escape(utf8_strtolower($order['email'])) . "'")->row['customer_id'] ?? 0);
		}

		if (!$customer_id) {
			return 0;
		}

		$count = 0;

		foreach ($this->db->query("SELECT `product_id`, `quantity` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "'")->rows as $line) {
			if (isset($plans[(int)$line['product_id']])) {
				$this->activate($customer_id, (int)$plans[(int)$line['product_id']]['plan_id'], (int)$line['quantity'], $order_id);

				$count++;
			}
		}

		return $count;
	}

	/**
	 * Order was refunded, reversed or cancelled after it activated a membership: take the time back.
	 */
	public function revokeOrder($order_id) {
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "primemember_history` WHERE `order_id` = '" . $order_id . "' AND `event` IN ('activated', 'renewed')")->rows;

		if (!$rows || $this->db->query("SELECT 1 FROM `" . DB_PREFIX . "primemember_history` WHERE `order_id` = '" . $order_id . "' AND `event` = 'revoked'")->num_rows) {
			return false;
		}

		$customer_id = (int)$rows[0]['customer_id'];
		$seconds = 0;

		foreach ($rows as $row) {
			$start = $row['date_end_before'] ? strtotime($row['date_end_before']) : strtotime($row['date_added']);
			$seconds += max(0, strtotime($row['date_end_after']) - $start);
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "primemember_member` SET `date_end` = DATE_SUB(`date_end`, INTERVAL " . (int)$seconds . " SECOND), `date_modified` = NOW() WHERE `customer_id` = '" . $customer_id . "'");

		$this->history($customer_id, 'revoked', $order_id, (int)$rows[0]['plan_id'], null, null, '');

		$member = $this->member($customer_id);

		if ($member && $member['status'] == 'active' && strtotime($member['date_end']) <= time()) {
			$this->end($customer_id, 'cancelled', false);
		}

		unset(self::$active[$customer_id]);

		return true;
	}

	/**
	 * Daily/hourly job: reminders before the end date, then expiries.
	 */
	public function maintain($limit = 100) {
		$result = ['reminded' => 0, 'expired' => 0];

		if (!$this->enabled()) {
			return $result;
		}

		$days = max(1, (int)$this->get('reminder_days'));

		$query = $this->db->query("SELECT `customer_id` FROM `" . DB_PREFIX . "primemember_member` WHERE `status` = 'active' AND `reminded` = '0' AND `date_end` > NOW() AND `date_end` <= DATE_ADD(NOW(), INTERVAL " . $days . " DAY) LIMIT " . (int)$limit);

		foreach ($query->rows as $row) {
			$this->db->query("UPDATE `" . DB_PREFIX . "primemember_member` SET `reminded` = '1' WHERE `customer_id` = '" . (int)$row['customer_id'] . "' AND `reminded` = '0'");

			if ($this->db->countAffected()) {
				$this->notify((int)$row['customer_id'], 'reminder');

				$result['reminded']++;
			}
		}

		$query = $this->db->query("SELECT `customer_id` FROM `" . DB_PREFIX . "primemember_member` WHERE `status` = 'active' AND `date_end` <= NOW() LIMIT " . (int)$limit);

		foreach ($query->rows as $row) {
			if ($this->end((int)$row['customer_id'], 'expired')) {
				$result['expired']++;
			}
		}

		return $result;
	}

	public function history($customer_id, $event, $order_id = 0, $plan_id = 0, $before = null, $after = null, $note = '') {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "primemember_history` SET `customer_id` = '" . $customer_id . "', `event` = '" . $this->db->escape($event) . "', `order_id` = '" . $order_id . "', `plan_id` = '" . $plan_id . "', `date_end_before` = " . ($before ? "'" . $this->db->escape($before) . "'" : 'NULL') . ", `date_end_after` = " . ($after ? "'" . $this->db->escape($after) . "'" : 'NULL') . ", `note` = '" . $this->db->escape(utf8_substr($note, 0, 255)) . "', `date_added` = NOW()");
	}

	// -------------------------------------------------------------- discounts

	/**
	 * Prime discount for each cart line, keyed by the line's cart_id (or array index).
	 *
	 * Each line gets the best matching rule (rules don't stack). Plan products are never discounted.
	 * $products are cart lines with product_id, total (price x quantity, without tax) and quantity.
	 */
	public function discounts($products) {
		$rules = $this->get('rules');

		if (!is_array($rules) || !$rules || !$products) {
			return [];
		}

		$plans = $this->planProducts();
		$ids = array_unique(array_map('intval', array_column($products, 'product_id')));
		$ids = $ids ? $ids : array(0);
		$categories = [];

		foreach ($this->db->query("SELECT `product_id`, `category_id` FROM `" . DB_PREFIX . "product_to_category` WHERE `product_id` IN (" . implode(',', $ids) . ")")->rows as $row) {
			$categories[(int)$row['product_id']][] = (int)$row['category_id'];
		}

		$discounts = [];

		foreach ($products as $key => $product) {
			$product_id = (int)$product['product_id'];
			$total = (float)$product['total'];

			if (isset($plans[$product_id]) || $total <= 0) {
				continue;
			}

			$best = 0.0;

			foreach ($rules as $rule) {
				$ids_rule = array_map('intval', (array)($rule['ids'] ?? []));

				$type = isset($rule['type']) ? $rule['type'] : 'all';

				if ($type == 'category') {
					$match = (bool)array_intersect(isset($categories[$product_id]) ? $categories[$product_id] : array(), $ids_rule);
				} elseif ($type == 'product') {
					$match = in_array($product_id, $ids_rule);
				} else {
					$match = true;
				}

				if (!$match) {
					continue;
				}

				$value = max(0, (float)($rule['value'] ?? 0));

				if (($rule['discount_type'] ?? 'P') == 'F') {
					$discount = min($total, $value * max(1, (int)$product['quantity']));
				} else {
					$discount = $total * min(100, $value) / 100;
				}

				$best = max($best, $discount);
			}

			if ($best > 0) {
				$discounts[$product['cart_id'] ?? $key] = round($best, 4);
			}
		}

		return $discounts;
	}

	// ---------------------------------------------------------------- coupons

	public function couponIds() {
		return array_map('intval', (array)$this->get('coupons'));
	}

	public function coupons() {
		$ids = $this->couponIds();

		if (!$ids) {
			return [];
		}

		return $this->db->query("SELECT `coupon_id`, `name`, `code`, `type`, `discount`, `shipping`, `total`, `date_end` FROM `" . DB_PREFIX . "coupon` WHERE `coupon_id` IN (" . implode(',', $ids) . ") AND `status` = '1' AND (`date_end` = '0000-00-00' OR `date_end` >= CURDATE()) ORDER BY `name`")->rows;
	}

	// ---------------------------------------------------------- contact info

	public function contact($customer_id) {
		return $this->db->query("SELECT * FROM `" . DB_PREFIX . "primemember_contact` WHERE `customer_id` = '" . (int)$customer_id . "'")->row;
	}

	public function saveContact($customer_id, $channel, $phone) {
		$channel = in_array($channel, ['whatsapp', 'viber']) ? $channel : '';

		$this->db->query("REPLACE INTO `" . DB_PREFIX . "primemember_contact` SET `customer_id` = '" . $customer_id . "', `channel` = '" . $channel . "', `phone` = '" . $this->db->escape(utf8_substr(preg_replace('/[^0-9+ ()\-]/', '', $phone), 0, 32)) . "', `date_modified` = NOW()");
	}

	// ---------------------------------------------------------- notifications

	/**
	 * Sends a status notification by email and, if the customer chose one, by WhatsApp or Viber.
	 */
	public function notify($customer_id, $event) {
		if (!in_array($event, self::EVENTS) || !$this->get('tpl_' . $event . '_status')) {
			return;
		}

		$customer = $this->db->query("SELECT `customer_id`, `firstname`, `lastname`, `email`, `telephone` FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . (int)$customer_id . "'")->row;

		if (!$customer) {
			return;
		}

		$member = $this->member($customer_id);
		$coupons = array_column($this->coupons(), 'code');

		$replace = [
			'{firstname}' => html_entity_decode($customer['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'  => html_entity_decode($customer['lastname'], ENT_QUOTES, 'UTF-8'),
			'{plan}'      => html_entity_decode((string)($member['plan'] ?? 'Prime'), ENT_QUOTES, 'UTF-8'),
			'{date_end}'  => !empty($member['date_end']) ? date('j M Y', strtotime($member['date_end'])) : '',
			'{days_left}' => !empty($member['date_end']) ? max(0, (int)ceil((strtotime($member['date_end']) - time()) / 86400)) : 0,
			'{benefits}'  => $this->benefitsText(),
			'{coupons}'   => $coupons ? implode(', ', $coupons) : '-',
			'{store}'     => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'),
			'{link}'      => $this->link()
		];

		$subject = strtr($this->text('tpl_' . $event . '_subject'), $replace);
		$message = strtr($this->text('tpl_' . $event . '_message'), $replace);

		$sent = [];

		if ($customer['email'] !== '' && $this->config->get('config_mail_engine')) {
			try {
				$this->mail($customer['email'], $subject, $message);

				$sent[] = 'email';
			} catch (\Throwable $e) {
				$sent[] = 'email failed';

				$this->registry->get('log')->write('Prime Membership: email to customer ' . $customer_id . ': ' . $e->getMessage());
			}
		}

		$result = $this->message($customer, $message);

		if ($result) {
			$sent[] = $result;
		}

		$this->history($customer_id, 'notify_' . $event, 0, 0, null, null, $sent ? implode(', ', $sent) : 'nothing sent (mail off, no messaging app)');
	}

	/**
	 * Sends a message to the customer's chosen messaging app. Returns a short log text, or '' when the
	 * customer did not choose an app (or the app is switched off in the settings).
	 */
	public function message($customer, $text) {
		$contact = $this->contact((int)$customer['customer_id']);
		$channel = $contact['channel'] ?? '';

		if (!$channel || !in_array($channel, (array)$this->get('channels'))) {
			return '';
		}

		$phone = ($contact['phone'] ?? '') !== '' ? $contact['phone'] : (string)$customer['telephone'];

		$result = $this->messenger()->send($channel, $phone, $text);

		if (!$result['ok']) {
			$this->registry->get('log')->write('Prime Membership: ' . $channel . ' message to customer ' . (int)$customer['customer_id'] . ' failed: ' . $result['info']);
		}

		return $channel . ($result['ok'] ? '' : ' failed: ' . utf8_substr($result['info'], 0, 120));
	}

	public function messenger() {
		require_once(__DIR__ . '/messenger.php');

		return new Messenger($this);
	}

	public function benefitsText() {
		$lines = array_filter(array_map('trim', preg_split('/\R/', $this->text('benefits'))));

		return $lines ? '- ' . implode("\n- ", $lines) : '';
	}

	/**
	 * Secret for the cron URL (OpenCart 3 has no cron system of its own). Created once.
	 */
	public function cronKey() {
		$key = (string)$this->get('cron_key');

		if ($key === '') {
			$key = bin2hex(random_bytes(16));

			$this->db->query("DELETE FROM `" . DB_PREFIX . "setting` WHERE `store_id` = '0' AND `code` = 'module_primemember' AND `key` = 'module_primemember_cron_key'");
			$this->db->query("INSERT INTO `" . DB_PREFIX . "setting` SET `store_id` = '0', `code` = 'module_primemember', `key` = 'module_primemember_cron_key', `value` = '" . $this->db->escape($key) . "', `serialized` = '0'");

			$this->settings = null;
		}

		return $key;
	}

	public function cronUrl() {
		$base = defined('HTTP_CATALOG') ? HTTP_CATALOG : (defined('HTTP_SERVER') ? HTTP_SERVER : (string)$this->config->get('config_url'));

		return rtrim($base, '/') . '/index.php?route=extension/event/primemember/cron&key=' . $this->cronKey();
	}

	public function storeName() {
		return html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
	}

	public function link() {
		$base = defined('HTTP_CATALOG') ? HTTP_CATALOG : (defined('HTTP_SERVER') ? HTTP_SERVER : (string)$this->config->get('config_url'));

		return rtrim($base, '/') . '/index.php?route=extension/account/prime';
	}

	private function mail($to, $subject, $message) {
		// Core's SMTP library sends "EHLO " . getenv('SERVER_NAME'), which is empty when cron.php runs from the CLI.
		if ((string)getenv('SERVER_NAME') === '') {
			putenv('SERVER_NAME=' . (parse_url($this->link(), PHP_URL_HOST) ?: 'localhost'));
		}

		$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$e = function ($value) {
			return htmlspecialchars($value, ENT_QUOTES, 'UTF-8');
		};

		$paragraphs = '';

		foreach (preg_split('/\R{2,}/', trim($message)) as $paragraph) {
			$paragraphs .= '<p style="margin:0 0 16px;line-height:1.55">' . nl2br($e($paragraph)) . '</p>';
		}

		// Plain links in the text become clickable.
		$paragraphs = preg_replace('~(https?://[^\s<]+)~', '<a href="$1" style="color:#e8590c">$1</a>', $paragraphs);

		$html = '<!DOCTYPE html><html><body style="margin:0;padding:24px;background:#f4f5f7;font-family:Arial,Helvetica,sans-serif;color:#212529">'
			. '<table role="presentation" width="100%" cellpadding="0" cellspacing="0"><tr><td align="center">'
			. '<table role="presentation" width="560" cellpadding="0" cellspacing="0" style="max-width:560px;background:#ffffff;border-radius:8px;border-top:6px solid #e8590c;padding:28px">'
			. '<tr><td><h1 style="font-size:20px;margin:0 0 18px">' . $e($store) . ' Prime</h1>' . $paragraphs
			. '<p style="margin:24px 0 0"><a href="' . $e($this->link()) . '" style="background:#e8590c;color:#ffffff;text-decoration:none;padding:12px 22px;border-radius:6px;display:inline-block;font-weight:bold">My Prime membership</a></p>'
			. '</td></tr></table></td></tr></table></body></html>';

		$mail = new \Mail($this->config->get('config_mail_engine'));
		$mail->parameter = $this->config->get('config_mail_parameter');
		$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
		$mail->smtp_username = $this->config->get('config_mail_smtp_username');
		$mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
		$mail->smtp_port = $this->config->get('config_mail_smtp_port');
		$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

		$mail->setTo($to);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender($store);
		$mail->setSubject($subject);
		$mail->setHtml($html);
		$mail->setText($message);
		$mail->send();
	}

	// ----------------------------------------------------------------- tables

	public function install() {
		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "primemember_plan` (
			`plan_id` INT(11) NOT NULL AUTO_INCREMENT,
			`name` VARCHAR(64) NOT NULL,
			`duration` INT(11) NOT NULL DEFAULT '1',
			`unit` VARCHAR(8) NOT NULL DEFAULT 'month',
			`price` DECIMAL(15,4) NOT NULL DEFAULT '0.0000',
			`product_id` INT(11) NOT NULL DEFAULT '0',
			`sort_order` INT(3) NOT NULL DEFAULT '0',
			`status` TINYINT(1) NOT NULL DEFAULT '1',
			PRIMARY KEY (`plan_id`),
			KEY `product_id` (`product_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "primemember_member` (
			`customer_id` INT(11) NOT NULL,
			`plan_id` INT(11) NOT NULL DEFAULT '0',
			`previous_group_id` INT(11) NOT NULL DEFAULT '0',
			`date_start` DATETIME NOT NULL,
			`date_end` DATETIME NOT NULL,
			`status` VARCHAR(16) NOT NULL DEFAULT 'active',
			`reminded` TINYINT(1) NOT NULL DEFAULT '0',
			`order_id` INT(11) NOT NULL DEFAULT '0',
			`date_added` DATETIME NOT NULL,
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`customer_id`),
			KEY `status_end` (`status`, `date_end`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "primemember_history` (
			`history_id` INT(11) NOT NULL AUTO_INCREMENT,
			`customer_id` INT(11) NOT NULL,
			`event` VARCHAR(32) NOT NULL,
			`order_id` INT(11) NOT NULL DEFAULT '0',
			`plan_id` INT(11) NOT NULL DEFAULT '0',
			`date_end_before` DATETIME DEFAULT NULL,
			`date_end_after` DATETIME DEFAULT NULL,
			`note` VARCHAR(255) NOT NULL DEFAULT '',
			`date_added` DATETIME NOT NULL,
			PRIMARY KEY (`history_id`),
			KEY `customer_id` (`customer_id`),
			KEY `order_id` (`order_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");

		$this->db->query("CREATE TABLE IF NOT EXISTS `" . DB_PREFIX . "primemember_contact` (
			`customer_id` INT(11) NOT NULL,
			`channel` VARCHAR(16) NOT NULL DEFAULT '',
			`phone` VARCHAR(32) NOT NULL DEFAULT '',
			`date_modified` DATETIME NOT NULL,
			PRIMARY KEY (`customer_id`)
		) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_general_ci");
	}

	public function uninstall() {
		// Core deletes the settings before this runs, so the Prime group ID is gone by now. Active members are
		// the ones still in the Prime group: they go back to the group they had before joining.
		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "primemember_member'")->num_rows) {
			$default = (int)$this->config->get('config_customer_group_id');

			$this->db->query("UPDATE `" . DB_PREFIX . "customer` c INNER JOIN `" . DB_PREFIX . "primemember_member` m ON (m.`customer_id` = c.`customer_id`) SET c.`customer_group_id` = IF(m.`previous_group_id` > 0, m.`previous_group_id`, '" . $default . "') WHERE m.`status` = 'active'");
		}

		// Plan products stay (old orders point to them) but are switched off.
		if ($this->db->query("SHOW TABLES LIKE '" . DB_PREFIX . "primemember_plan'")->num_rows) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` p INNER JOIN `" . DB_PREFIX . "primemember_plan` pp ON (pp.`product_id` = p.`product_id`) SET p.`status` = '0'");
		}

		foreach (['plan', 'member', 'history', 'contact'] as $table) {
			$this->db->query("DROP TABLE IF EXISTS `" . DB_PREFIX . "primemember_" . $table . "`");
		}
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Discountonnextpurchase\Module;
/**
 * DiscountOnNextPurchase: issues and emails a next-order coupon when an order
 * reaches a configured status and satisfies total/group/frequency conditions.
 */
class Discountonnextpurchase extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/discountonnextpurchase/module/discountonnextpurchase';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_discountonnextpurchase_module_discountonnextpurchase;
	}

	private function settings(int $store_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_discountonnextpurchase', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_discountonnextpurchase', 0);
		}

		$defaults = [
			'module_discountonnextpurchase_status'          => 0,
			'module_discountonnextpurchase_order_statuses'  => [],
			'module_discountonnextpurchase_min_order_total' => 0,
			'module_discountonnextpurchase_customer_groups' => [],
			'module_discountonnextpurchase_frequency'       => 'every_order',
			'module_discountonnextpurchase_discount_type'   => 'P',
			'module_discountonnextpurchase_discount'        => 10,
			'module_discountonnextpurchase_min_cart_total'  => 0,
			'module_discountonnextpurchase_valid_days'      => 14,
			'module_discountonnextpurchase_logged_only'     => 1,
			'module_discountonnextpurchase_free_shipping'   => 0,
			'module_discountonnextpurchase_prefix'          => 'NEXT',
			'module_discountonnextpurchase_products'        => [],
			'module_discountonnextpurchase_categories'      => [],
			'module_discountonnextpurchase_text'            => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	/**
	 * Event: catalog/model/checkout/order.addHistory/after
	 */
	public function onOrderHistory(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($args[0] ?? 0);
		$order_status_id = (int)($args[1] ?? 0);
		if (!$order_id || !$order_status_id) {
			return;
		}

		$order = $this->model()->getOrder($order_id);
		if (!$order) {
			return;
		}

		$store_id = (int)$order['store_id'];
		$settings = $this->settings($store_id);

		if (empty($settings['module_discountonnextpurchase_status'])) {
			return;
		}

		$allowed_statuses = array_map('intval', (array)$settings['module_discountonnextpurchase_order_statuses']);
		if (!in_array($order_status_id, $allowed_statuses, true)) {
			return;
		}

		if ((float)$order['total'] < (float)$settings['module_discountonnextpurchase_min_order_total']) {
			return;
		}

		$groups = array_filter(array_map('intval', (array)$settings['module_discountonnextpurchase_customer_groups']), fn($g) => $g > 0);
		if ($groups && !in_array((int)$order['customer_group_id'], $groups, true)) {
			return;
		}

		$email = strtolower(trim((string)$order['email']));
		if ($email === '' || $this->model()->hasOrderLog($order_id)) {
			return;
		}

		if ($settings['module_discountonnextpurchase_frequency'] === 'once_per_customer') {
			if ($this->model()->hasCustomerLog((int)$order['customer_id'], $email)) {
				return;
			}
		}

		$coupon = $this->model()->createNextPurchaseCoupon($order, $settings);
		$this->sendCouponEmail($order, $coupon, $settings);
	}

	private function sendCouponEmail(array $order, array $coupon, array $settings): void {
		$email = trim((string)$order['email']);
		if ($email === '' || !$this->config->get('config_mail_engine')) {
			return;
		}

		$this->load->language($this->route);
		$texts = (array)$settings['module_discountonnextpurchase_text'];
		$lid = (int)$order['language_id'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		$subject_tpl = !empty($row['email_subject']) ? (string)$row['email_subject'] : 'Thanks for order #{order_id}! Here is {discount} off your next order';
		$body_tpl = !empty($row['email_body']) ? (string)$row['email_body'] : "Hi {firstname},\n\nUse coupon code {code} to save {discount} on your next purchase (expires {expires}).";

		$currency = (string)$order['currency_code'];
		$min_cart = (float)$settings['module_discountonnextpurchase_min_cart_total'];

		$vars = [
			'{firstname}'      => html_entity_decode((string)$order['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'       => html_entity_decode((string)$order['lastname'], ENT_QUOTES, 'UTF-8'),
			'{order_id}'       => (string)$order['order_id'],
			'{order_total}'    => $this->currency->format((float)$order['total'], $currency, (float)$order['currency_value']),
			'{code}'           => $coupon['code'],
			'{discount}'       => $coupon['discount_text'],
			'{min_cart_total}' => $min_cart > 0 ? $this->currency->format($min_cart, $currency, 1.0) : $this->language->get('text_no_min'),
			'{expires}'        => date((string)$this->language->get('date_format_short'), strtotime($coupon['date_end'])),
			'{store}'          => html_entity_decode((string)$order['store_name'], ENT_QUOTES, 'UTF-8')
		];

		$subject = strtr($subject_tpl, $vars);
		$plain = strtr($body_tpl, $vars);

		$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
		$html_vars = array_map($e, $vars);
		$html_vars['{code}'] = '<span style="display:inline-block;padding:8px 14px;border:2px dashed #f6821f;border-radius:6px;font:bold 18px/1.2 Consolas,monospace;letter-spacing:1.5px;color:#111827;">' . $e($coupon['code']) . '</span>';
		$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;max-width:560px;"><p>' . nl2br(strtr($e($body_tpl), $html_vars)) . '</p></div>';

		try {
			$option = [
				'parameter'     => $this->config->get('config_mail_parameter'),
				'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
				'smtp_username' => $this->config->get('config_mail_smtp_username'),
				'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
				'smtp_port'     => $this->config->get('config_mail_smtp_port'),
				'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
			];

			$mail = new \Opencart\System\Library\Mail((string)$this->config->get('config_mail_engine'), $option);
			$mail->setTo($email);
			$mail->setFrom((string)$this->config->get('config_email'));
			$mail->setSender(html_entity_decode((string)$order['store_name'], ENT_QUOTES, 'UTF-8'));
			$mail->setSubject($subject);
			$mail->setHtml($html);
			$mail->setText($plain);
			$mail->send();
		} catch (\Throwable $e) {
		}
	}
}

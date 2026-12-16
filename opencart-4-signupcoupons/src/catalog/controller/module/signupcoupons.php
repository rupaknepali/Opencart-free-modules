<?php
namespace Opencart\Catalog\Controller\Extension\Signupcoupons\Module;
/**
 * SignUpCoupons: registration coupon creation + email + above-the-banner promo bar.
 */
class Signupcoupons extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/signupcoupons/module/signupcoupons';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_signupcoupons_module_signupcoupons;
	}

	private function settings(): array {
		$store_id = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_signupcoupons', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_signupcoupons', 0);
		}

		$defaults = [
			'module_signupcoupons_status'        => 0,
			'module_signupcoupons_discount_type' => 'P',
			'module_signupcoupons_discount'      => 10,
			'module_signupcoupons_min_total'     => 0,
			'module_signupcoupons_valid_days'    => 3,
			'module_signupcoupons_prefix'        => 'WELCOME',
			'module_signupcoupons_auto_apply'    => 1,
			'module_signupcoupons_products'      => [],
			'module_signupcoupons_categories'    => [],
			'module_signupcoupons_bar_status'    => 1,
			'module_signupcoupons_bar_hide_auth' => 1,
			'module_signupcoupons_bar_bg'        => '#111827',
			'module_signupcoupons_bar_color'     => '#ffffff',
			'module_signupcoupons_bar_border'    => '#f6821f',
			'module_signupcoupons_text'          => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	private function textForLang(array $settings): array {
		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_signupcoupons_text'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		return [
			'bar_text'      => (string)($row['bar_text'] ?? 'Register today and get {discount} off your first order!'),
			'bar_btn'       => (string)($row['bar_btn'] ?? 'Sign Up Now'),
			'email_subject' => !empty($row['email_subject']) ? (string)$row['email_subject'] : 'Welcome to {store}! Your {discount} coupon: {code}',
			'email_body'    => !empty($row['email_body']) ? (string)$row['email_body'] : "Hi {firstname},\n\nUse coupon code {code} to save {discount} before {expires}."
		];
	}

	private function discountLabel(array $settings): string {
		$amount = (float)$settings['module_signupcoupons_discount'];
		if ($settings['module_signupcoupons_discount_type'] === 'F') {
			return $this->currency->format($amount, $this->session->data['currency'] ?? (string)$this->config->get('config_currency'));
		}

		return rtrim(rtrim(number_format($amount, 2, '.', ''), '0'), '.') . '%';
	}

	/**
	 * Event: catalog/model/account/customer.addCustomer/after
	 */
	public function onRegister(string &$route, array &$args, mixed &$output): void {
		$customer_id = (int)$output;
		if (!$customer_id) {
			return;
		}

		$settings = $this->settings();
		if (empty($settings['module_signupcoupons_status'])) {
			return;
		}

		$customer = (array)($args[0] ?? []);
		$store_id = (int)$this->config->get('config_store_id');

		$coupon = $this->model()->createCoupon($customer_id, $store_id, $customer, $settings);

		if (!empty($settings['module_signupcoupons_auto_apply'])) {
			$this->session->data['coupon'] = $coupon['code'];
		}
		$this->session->data['signupcoupons_notice'] = $coupon['code'];

		$email = trim((string)($customer['email'] ?? ''));
		if ($email !== '' && $this->config->get('config_mail_engine')) {
			$this->sendCouponEmail($email, $customer, $coupon, $settings);
		}
	}

	private function sendCouponEmail(string $to, array $customer, array $coupon, array $settings): void {
		$this->load->language($this->route);
		$text = $this->textForLang($settings);
		$currency = $this->session->data['currency'] ?? (string)$this->config->get('config_currency');
		$min_total = (float)$settings['module_signupcoupons_min_total'];
		$days = max(1, (int)$settings['module_signupcoupons_valid_days']);

		$vars = [
			'{firstname}' => html_entity_decode((string)($customer['firstname'] ?? ''), ENT_QUOTES, 'UTF-8'),
			'{lastname}'  => html_entity_decode((string)($customer['lastname'] ?? ''), ENT_QUOTES, 'UTF-8'),
			'{code}'      => $coupon['code'],
			'{discount}'  => $this->discountLabel($settings),
			'{min_total}' => $min_total > 0 ? $this->currency->format($min_total, $currency) : $this->language->get('text_no_min'),
			'{expires}'   => date((string)$this->language->get('date_format_short'), strtotime($coupon['date_end'])),
			'{days}'      => (string)$days,
			'{store}'     => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8')
		];

		$subject = strtr($text['email_subject'], $vars);
		$plain = strtr($text['email_body'], $vars);
		$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');

		$html_vars = array_map($e, $vars);
		$html_vars['{code}'] = '<span style="display:inline-block;padding:8px 14px;border:2px dashed #f6821f;border-radius:6px;font:bold 18px/1.2 Consolas,monospace;letter-spacing:1.5px;color:#111827;">' . $e($coupon['code']) . '</span>';

		$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;max-width:560px;"><p>' . nl2br(strtr($e($text['email_body']), $html_vars)) . '</p></div>';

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
			$mail->setTo($to);
			$mail->setFrom((string)$this->config->get('config_email'));
			$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
			$mail->setSubject($subject);
			$mail->setHtml($html);
			$mail->setText($plain);
			$mail->send();
		} catch (\Throwable $e) {
			// Do not interrupt registration if local mail transport is unavailable.
		}
	}

	/**
	 * Event: catalog/view/common/header/after
	 */
	public function bannerBar(string &$route, array &$args, string &$output): void {
		$settings = $this->settings();
		if (empty($settings['module_signupcoupons_status'])) {
			return;
		}

		$this->load->language($this->route);
		$text = $this->textForLang($settings);
		$discount = $this->discountLabel($settings);

		$is_welcome = false;
		$message = '';
		$btn_text = '';
		$btn_href = '';

		if (!empty($this->session->data['signupcoupons_notice'])) {
			$code = (string)$this->session->data['signupcoupons_notice'];
			unset($this->session->data['signupcoupons_notice']);
			$is_welcome = true;
			$message = sprintf($this->language->get('text_welcome_notice'), $discount, $code);
		} elseif (!empty($settings['module_signupcoupons_bar_status'])) {
			if (!empty($settings['module_signupcoupons_bar_hide_auth']) && $this->customer->isLogged()) {
				return;
			}
			if (($this->request->cookie['oc_signupcoupons_hide'] ?? '') === '1') {
				return;
			}
			$days = max(1, (int)$settings['module_signupcoupons_valid_days']);
			$message = strtr($text['bar_text'], [
				'{discount}' => $discount,
				'{days}'     => (string)$days,
				'{store}'    => html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8')
			]);
			$btn_text = trim($text['bar_btn']);
			$btn_href = html_entity_decode($this->url->link('account/register', 'language=' . $this->config->get('config_language')), ENT_QUOTES, 'UTF-8');
		}

		if (trim($message) === '') {
			return;
		}

		$data = [
			'is_welcome' => $is_welcome,
			'message'    => $message,
			'btn_text'   => $btn_text,
			'btn_href'   => $btn_href,
			'bg'         => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$settings['module_signupcoupons_bar_bg']) ? $settings['module_signupcoupons_bar_bg'] : '#111827',
			'color'      => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$settings['module_signupcoupons_bar_color']) ? $settings['module_signupcoupons_bar_color'] : '#ffffff',
			'border'     => preg_match('/^#[0-9a-fA-F]{6}$/', (string)$settings['module_signupcoupons_bar_border']) ? $settings['module_signupcoupons_bar_border'] : '#f6821f'
		];

		$html = $this->load->view('extension/signupcoupons/module/signupcoupons_bar', $data);

		if (preg_match('/<body[^>]*>/i', $output, $match, PREG_OFFSET_CAPTURE)) {
			$position = $match[0][1] + strlen($match[0][0]);
			$output = substr_replace($output, $html, $position, 0);
		}
	}
}

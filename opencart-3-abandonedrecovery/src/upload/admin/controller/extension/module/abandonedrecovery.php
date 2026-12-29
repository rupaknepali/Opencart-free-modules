<?php
/**
 * Signed One-Click Abandoned Checkout Recovery for OpenCart 3.0.5.1.
 */
class ControllerExtensionModuleAbandonedrecovery extends Controller {
	private $error = array();
	private $route = 'extension/module/abandonedrecovery';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_abandonedrecovery;
	}

	private function getSettings(): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_abandonedrecovery');

		$defaults = array(
			'module_abandonedrecovery_status'          => 0,
			'module_abandonedrecovery_secret_key'      => '',
			'module_abandonedrecovery_delay_minutes'   => 60,
			'module_abandonedrecovery_coupon_discount' => 10,
			'module_abandonedrecovery_coupon_days'     => 3,
			'module_abandonedrecovery_email_subject'   => 'You left items in your cart at {store}',
			'module_abandonedrecovery_sort_order'      => 1
		);

		$out = array();
		foreach ($defaults as $key => $value) {
			$out[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		if ($out['module_abandonedrecovery_secret_key'] === '') {
			$out['module_abandonedrecovery_secret_key'] = bin2hex(random_bytes(24));
		}

		return $out;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTable();

		$this->load->model('setting/setting');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$secret = preg_replace('/[^a-fA-F0-9]/', '', (string)($post['module_abandonedrecovery_secret_key'] ?? ''));
			if (strlen($secret) < 16) {
				$secret = bin2hex(random_bytes(24));
			}

			$delay = max(1, min(10080, (int)($post['module_abandonedrecovery_delay_minutes'] ?? 60)));
			$discount = max(0, min(90, (float)($post['module_abandonedrecovery_coupon_discount'] ?? 10)));
			$days = max(1, min(90, (int)($post['module_abandonedrecovery_coupon_days'] ?? 3)));
			$subject = trim((string)($post['module_abandonedrecovery_email_subject'] ?? ''));
			if ($subject === '') {
				$subject = 'You left items in your cart at {store}';
			}

			$this->model_setting_setting->editSetting('module_abandonedrecovery', array(
				'module_abandonedrecovery_status'          => (int)!empty($post['module_abandonedrecovery_status']),
				'module_abandonedrecovery_secret_key'      => $secret,
				'module_abandonedrecovery_delay_minutes'   => $delay,
				'module_abandonedrecovery_coupon_discount' => $discount,
				'module_abandonedrecovery_coupon_days'     => $days,
				'module_abandonedrecovery_email_subject'   => $subject,
				'module_abandonedrecovery_sort_order'      => (int)($post['module_abandonedrecovery_sort_order'] ?? 1)
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['send_url'] = html_entity_decode($this->url->link($this->route . '/sendReminder', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$settings = $this->getSettings();
		$data += $settings;

		$data['cron_url'] = rtrim(HTTP_CATALOG, '/') . '/index.php?route=extension/module/abandonedrecovery/cron&key=' . urlencode((string)$settings['module_abandonedrecovery_secret_key']);

		$stats = $this->model()->getStats();
		$data['stats'] = array(
			'pending'           => (int)$stats['pending'],
			'sent'              => (int)$stats['sent'],
			'recovered'         => (int)$stats['recovered'],
			'recovered_revenue' => $this->currency->format((float)$stats['recovered_revenue'], (string)$this->config->get('config_currency'))
		);

		$rows = $this->model()->getAbandonedCarts(50);
		$data['carts'] = array();

		foreach ($rows as $row) {
			$items = json_decode((string)$row['cart_json'], true) ?: array();
			$summary = array();
			foreach ($items as $item) {
				$name = (string)($item['name'] ?? ('Product #' . (int)($item['product_id'] ?? 0)));
				$qty = max(1, (int)($item['quantity'] ?? 1));
				$summary[] = $name . ' x' . $qty;
			}

			$currency_code = (string)$row['currency_code'] ?: (string)$this->config->get('config_currency');

			$data['carts'][] = array(
				'abandoned_id'    => (int)$row['abandoned_id'],
				'email'           => (string)$row['email'],
				'firstname'       => (string)$row['firstname'],
				'items_summary'   => implode(', ', $summary),
				'total_formatted' => $this->currency->format((float)$row['total'], $currency_code),
				'coupon_code'     => (string)$row['coupon_code'],
				'status'          => (string)$row['status'],
				'reminder_count'  => (int)$row['reminder_count'],
				'order_id'        => (int)$row['order_id'],
				'updated_at'      => (string)$row['updated_at']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function sendReminder(): void {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		$abandoned_id = (int)($this->request->post['abandoned_id'] ?? 0);
		$row = $abandoned_id > 0 ? $this->model()->getAbandonedCart($abandoned_id) : array();

		if (!$json && !$row) {
			$json['error'] = $this->language->get('error_not_found');
		}

		if (!$json && $row['status'] === 'recovered') {
			$json['error'] = $this->language->get('error_already_recovered');
		}

		if (!$json) {
			$settings = $this->getSettings();
			$secret = (string)$settings['module_abandonedrecovery_secret_key'];
			$token = (string)$row['token'];
			$sig = hash_hmac('sha256', $token, $secret);

			$restore_url = rtrim(HTTP_CATALOG, '/') . '/index.php?route=extension/module/abandonedrecovery/restore&token=' . urlencode($token) . '&sig=' . urlencode($sig);

			$coupon_code = (string)$row['coupon_code'];
			$discount = (float)$settings['module_abandonedrecovery_coupon_discount'];
			$days = (int)$settings['module_abandonedrecovery_coupon_days'];

			if ($coupon_code === '' && $discount > 0) {
				$coupon_code = $this->model()->createSingleUseCoupon($discount, $days);
			}

			$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
			$subject = str_replace('{store}', $store_name, html_entity_decode((string)$settings['module_abandonedrecovery_email_subject'], ENT_QUOTES, 'UTF-8'));

			$items = json_decode((string)$row['cart_json'], true) ?: array();
			$currency_code = (string)$row['currency_code'] ?: (string)$this->config->get('config_currency');

			$html = $this->buildEmailHtml($store_name, (string)$row['firstname'], $items, (float)$row['total'], $currency_code, $restore_url, $coupon_code, $discount, $days);
			$plain = $this->buildEmailText($store_name, (string)$row['firstname'], $items, $restore_url, $coupon_code, $discount, $days);

			$sent = $this->sendMail((string)$row['email'], $subject, $html, $plain);

			if ($sent) {
				$this->model()->markSent($abandoned_id, $coupon_code);
				$json['success'] = sprintf($this->language->get('text_reminder_sent'), (string)$row['email']);
				$json['coupon_code'] = $coupon_code;
			} else {
				$json['error'] = $this->language->get('error_mail_disabled');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function buildEmailHtml(string $store_name, string $firstname, array $items, float $total, string $currency_code, string $restore_url, string $coupon_code, float $discount, int $days): string {
		$greeting = $firstname !== '' ? 'Hi ' . htmlspecialchars($firstname, ENT_QUOTES, 'UTF-8') . ',' : 'Hi there,';
		$rows_html = '';
		foreach ($items as $item) {
			$name = htmlspecialchars((string)($item['name'] ?? 'Product'), ENT_QUOTES, 'UTF-8');
			$qty = max(1, (int)($item['quantity'] ?? 1));
			$rows_html .= '<tr><td style="padding:8px 0;border-bottom:1px solid #eee;">' . $name . '</td><td style="padding:8px 0;border-bottom:1px solid #eee;text-align:right;">x' . $qty . '</td></tr>';
		}

		$coupon_block = '';
		if ($coupon_code !== '' && $discount > 0) {
			$coupon_block = '<p style="margin:16px 0;padding:12px;background:#fff7ed;border:1px solid #fdba74;border-radius:6px;">Use code <strong>' . htmlspecialchars($coupon_code, ENT_QUOTES, 'UTF-8') . '</strong> for <strong>' . (float)$discount . '% off</strong> (valid for ' . $days . ' days). It will be applied automatically when you click below.</p>';
		}

		return '<div style="font-family:Arial,sans-serif;max-width:600px;margin:0 auto;color:#1f2937;">'
			. '<h2 style="color:#111827;">' . htmlspecialchars($store_name, ENT_QUOTES, 'UTF-8') . '</h2>'
			. '<p>' . $greeting . '</p>'
			. '<p>You left the following items in your shopping cart:</p>'
			. '<table style="width:100%;border-collapse:collapse;margin:12px 0;">' . $rows_html . '</table>'
			. '<p><strong>Total: ' . htmlspecialchars($this->currency->format($total, $currency_code), ENT_QUOTES, 'UTF-8') . '</strong></p>'
			. $coupon_block
			. '<p style="margin:24px 0;"><a href="' . htmlspecialchars($restore_url, ENT_QUOTES, 'UTF-8') . '" style="display:inline-block;padding:12px 24px;background:#ea580c;color:#ffffff;text-decoration:none;border-radius:6px;font-weight:bold;">Restore My Cart</a></p>'
			. '</div>';
	}

	private function buildEmailText(string $store_name, string $firstname, array $items, string $restore_url, string $coupon_code, float $discount, int $days): string {
		$lines = array($store_name, '');
		$lines[] = $firstname !== '' ? 'Hi ' . $firstname . ',' : 'Hi there,';
		$lines[] = '';
		foreach ($items as $item) {
			$lines[] = '- ' . (string)($item['name'] ?? 'Product') . ' x' . max(1, (int)($item['quantity'] ?? 1));
		}
		if ($coupon_code !== '' && $discount > 0) {
			$lines[] = '';
			$lines[] = 'Use coupon code ' . $coupon_code . ' for ' . $discount . '% off (valid ' . $days . ' days).';
		}
		$lines[] = '';
		$lines[] = 'Restore your cart in one click: ' . $restore_url;

		return implode("\n", $lines);
	}

	private function sendMail(string $to, string $subject, string $html, string $plain): bool {
		if (!$this->config->get('config_mail_engine')) {
			return false;
		}

		try {
			$mail = new \Mail((string)$this->config->get('config_mail_engine'));
			$mail->parameter = $this->config->get('config_mail_parameter');
			$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
			$mail->smtp_username = $this->config->get('config_mail_smtp_username');
			$mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
			$mail->smtp_port = $this->config->get('config_mail_smtp_port');
			$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');
			$mail->setTo($to);
			$mail->setFrom((string)$this->config->get('config_email'));
			$mail->setSender(html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8'));
			$mail->setSubject($subject);
			$mail->setHtml($html);
			$mail->setText($plain);
			$mail->send();

			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}

	public function install(): void {
		$this->model()->install();

		$this->load->model('setting/setting');
		$existing = $this->model_setting_setting->getSetting('module_abandonedrecovery');
		if (empty($existing['module_abandonedrecovery_secret_key'])) {
			$this->model_setting_setting->editSetting('module_abandonedrecovery', array(
				'module_abandonedrecovery_status'          => 0,
				'module_abandonedrecovery_secret_key'      => bin2hex(random_bytes(24)),
				'module_abandonedrecovery_delay_minutes'   => 60,
				'module_abandonedrecovery_coupon_discount' => 10,
				'module_abandonedrecovery_coupon_days'     => 3,
				'module_abandonedrecovery_email_subject'   => 'You left items in your cart at {store}',
				'module_abandonedrecovery_sort_order'      => 1
			));
		}

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('abandonedrecovery_capture');
		$this->model_setting_event->deleteEventByCode('abandonedrecovery_recovered');

		$this->model_setting_event->addEvent('abandonedrecovery_capture', 'catalog/view/checkout/checkout/after', 'extension/module/abandonedrecovery/injectCapture', 1, 1);
		$this->model_setting_event->addEvent('abandonedrecovery_recovered', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/abandonedrecovery/markRecovered', 1, 1);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('abandonedrecovery_capture');
		$this->model_setting_event->deleteEventByCode('abandonedrecovery_recovered');
	}
}

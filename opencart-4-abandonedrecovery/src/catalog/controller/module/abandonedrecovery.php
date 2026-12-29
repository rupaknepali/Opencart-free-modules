<?php
namespace Opencart\Catalog\Controller\Extension\Abandonedrecovery\Module;
/**
 * Catalog controller for Signed One-Click Abandoned Checkout Recovery (OpenCart 4.1.0.4).
 */
class Abandonedrecovery extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/abandonedrecovery/module/abandonedrecovery';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_abandonedrecovery_module_abandonedrecovery;
	}

	/**
	 * Event: catalog/view/checkout/checkout/after
	 * Injects a non-blocking JS listener on checkout email inputs.
	 */
	public function injectCapture(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_abandonedrecovery_status')) {
			return;
		}

		$capture_url = html_entity_decode($this->url->link($this->route . '.capture', 'language=' . $this->config->get('config_language')), ENT_QUOTES, 'UTF-8');

		$script = "\n<script type=\"text/javascript\">\n"
			. "(function(){\n"
			. "  var url = " . json_encode($capture_url) . ";\n"
			. "  var lastSent = '';\n"
			. "  function sendEmail(email, firstname) {\n"
			. "    email = (email || '').trim();\n"
			. "    if (!email || email.indexOf('@') === -1 || email === lastSent) return;\n"
			. "    lastSent = email;\n"
			. "    var body = new URLSearchParams();\n"
			. "    body.append('email', email);\n"
			. "    if (firstname) body.append('firstname', firstname.trim());\n"
			. "    fetch(url, { method: 'POST', credentials: 'same-origin', body: body }).catch(function(){});\n"
			. "  }\n"
			. "  function handleEvent(e) {\n"
			. "    var t = e.target;\n"
			. "    if (!t || !t.matches) return;\n"
			. "    if (t.matches('#input-email, input[name=\"email\"], input[type=\"email\"]')) {\n"
			. "      var fn = document.querySelector('#input-firstname, input[name=\"firstname\"]');\n"
			. "      sendEmail(t.value, fn ? fn.value : '');\n"
			. "    }\n"
			. "  }\n"
			. "  document.addEventListener('blur', handleEvent, true);\n"
			. "  document.addEventListener('change', handleEvent, true);\n"
			. "  document.addEventListener('DOMContentLoaded', function(){\n"
			. "    var em = document.querySelector('#input-email, input[name=\"email\"], input[type=\"email\"]');\n"
			. "    var fn = document.querySelector('#input-firstname, input[name=\"firstname\"]');\n"
			. "    if (em && em.value) sendEmail(em.value, fn ? fn.value : '');\n"
			. "  });\n"
			. "})();\n"
			. "</script>\n";

		if (stripos($output, '</body>') !== false) {
			$output = str_ireplace('</body>', $script . '</body>', $output);
		} else {
			$output .= $script;
		}
	}

	/**
	 * POST endpoint: captures current cart->getProducts(), email, total, currency.
	 */
	public function capture(): void {
		$json = [];

		if (!$this->config->get('module_abandonedrecovery_status') || $this->request->server['REQUEST_METHOD'] !== 'POST') {
			$json['ok'] = false;
		} else {
			$email = strtolower(trim((string)($this->request->post['email'] ?? '')));
			if ($email === '' && $this->customer->isLogged()) {
				$email = strtolower(trim((string)$this->customer->getEmail()));
			}

			$firstname = trim((string)($this->request->post['firstname'] ?? ''));
			if ($firstname === '' && $this->customer->isLogged()) {
				$firstname = trim((string)$this->customer->getFirstName());
			}

			$products = $this->cart->getProducts();

			if (filter_var($email, FILTER_VALIDATE_EMAIL) && $products) {
				$items = [];
				$total = 0.0;

				foreach ($products as $product) {
					$option_map = [];
					foreach ((array)($product['option'] ?? []) as $opt) {
						$poid = (int)($opt['product_option_id'] ?? 0);
						if (!$poid) {
							continue;
						}
						if (($opt['type'] ?? '') === 'checkbox') {
							$option_map[$poid][] = (int)$opt['product_option_value_id'];
						} elseif (!empty($opt['product_option_value_id'])) {
							$option_map[$poid] = (int)$opt['product_option_value_id'];
						} else {
							$option_map[$poid] = (string)($opt['value'] ?? '');
						}
					}

					$items[] = [
						'product_id'           => (int)$product['product_id'],
						'name'                 => (string)$product['name'],
						'quantity'             => max(1, (int)$product['quantity']),
						'option'               => $option_map,
						'subscription_plan_id' => (int)($product['subscription']['subscription_plan_id'] ?? 0)
					];

					$total += (float)$product['total'];
				}

				$this->model()->upsertAbandoned(
					(int)$this->config->get('config_store_id'),
					(int)$this->customer->getId(),
					$email,
					$firstname,
					$items,
					$total,
					(string)$this->session->data['currency'] ?: (string)$this->config->get('config_currency')
				);

				$json['ok'] = true;
			} else {
				$json['ok'] = false;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Signed one-click restore endpoint.
	 */
	public function restore(): void {
		$this->load->language($this->route);

		$token = trim((string)($this->request->get['token'] ?? ''));
		$sig = trim((string)($this->request->get['sig'] ?? ''));
		$secret = (string)$this->config->get('module_abandonedrecovery_secret_key');

		$cart_url = $this->url->link('checkout/cart', 'language=' . $this->config->get('config_language'), true);

		if ($token === '' || $sig === '' || $secret === '') {
			$this->response->redirect($cart_url);
			return;
		}

		$expected = hash_hmac('sha256', $token, $secret);
		if (!hash_equals($expected, $sig)) {
			$this->session->data['error'] = $this->language->get('error_invalid_link');
			$this->response->redirect($cart_url);
			return;
		}

		$row = $this->model()->getByToken($token);
		if (!$row || $row['status'] === 'recovered') {
			$this->response->redirect($cart_url);
			return;
		}

		$items = json_decode((string)$row['cart_json'], true) ?: [];
		if ($items) {
			$this->cart->clear();

			foreach ($items as $item) {
				$product_id = (int)($item['product_id'] ?? 0);
				$quantity = max(1, (int)($item['quantity'] ?? 1));
				$option = is_array($item['option'] ?? null) ? $item['option'] : [];
				$subscription_plan_id = (int)($item['subscription_plan_id'] ?? 0);

				if ($product_id > 0) {
					$this->cart->add($product_id, $quantity, $option, $subscription_plan_id);
				}
			}
		}

		if (!empty($row['coupon_code'])) {
			$this->session->data['coupon'] = (string)$row['coupon_code'];
		}

		$this->session->data['success'] = $this->language->get('text_restored');
		$this->response->redirect($cart_url);
	}

	/**
	 * Event: catalog/model/checkout/order.addHistory/after
	 */
	public function markRecovered(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($args[0] ?? 0);
		if ($order_id <= 0) {
			return;
		}

		$this->load->model('checkout/order');
		$order_info = $this->model_checkout_order->getOrder($order_id);
		if (!$order_info) {
			return;
		}

		$this->model()->markRecovered(
			$order_id,
			(int)($order_info['store_id'] ?? 0),
			(int)($order_info['customer_id'] ?? 0),
			strtolower(trim((string)($order_info['email'] ?? '')))
		);
	}

	/**
	 * Secret-protected cron endpoint for automatic reminders.
	 */
	public function cron(): void {
		$key = (string)($this->request->get['key'] ?? '');
		$secret = (string)$this->config->get('module_abandonedrecovery_secret_key');

		if ($secret === '' || $key === '' || !hash_equals($secret, $key)) {
			$this->response->addHeader('HTTP/1.1 403 Forbidden');
			$this->response->setOutput(json_encode(['error' => 'Forbidden']));
			return;
		}

		if (!$this->config->get('module_abandonedrecovery_status')) {
			$this->response->addHeader('Content-Type: application/json');
			$this->response->setOutput(json_encode(['sent' => 0, 'status' => 'disabled']));
			return;
		}

		$delay = max(1, (int)$this->config->get('module_abandonedrecovery_delay_minutes'));
		$discount = (float)$this->config->get('module_abandonedrecovery_coupon_discount');
		$days = max(1, (int)$this->config->get('module_abandonedrecovery_coupon_days'));
		$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$subject_tpl = html_entity_decode((string)$this->config->get('module_abandonedrecovery_email_subject'), ENT_QUOTES, 'UTF-8');
		if ($subject_tpl === '') {
			$subject_tpl = 'You left items in your cart at {store}';
		}
		$subject = str_replace('{store}', $store_name, $subject_tpl);

		$due = $this->model()->getDuePending($delay, 25);
		$sent_count = 0;

		foreach ($due as $row) {
			$token = (string)$row['token'];
			$sig = hash_hmac('sha256', $token, $secret);
			$restore_url = html_entity_decode($this->url->link($this->route . '.restore', 'language=' . $this->config->get('config_language') . '&token=' . urlencode($token) . '&sig=' . urlencode($sig), true), ENT_QUOTES, 'UTF-8');

			$coupon_code = (string)$row['coupon_code'];
			if ($coupon_code === '' && $discount > 0) {
				$coupon_code = $this->model()->createSingleUseCoupon($discount, $days);
			}

			$items = json_decode((string)$row['cart_json'], true) ?: [];
			$currency_code = (string)$row['currency_code'] ?: (string)$this->config->get('config_currency');

			$html = $this->buildEmailHtml($store_name, (string)$row['firstname'], $items, (float)$row['total'], $currency_code, $restore_url, $coupon_code, $discount, $days);
			$plain = $this->buildEmailText($store_name, (string)$row['firstname'], $items, $restore_url, $coupon_code, $discount, $days);

			if ($this->sendMail((string)$row['email'], $subject, $html, $plain)) {
				$this->model()->markSent((int)$row['abandoned_id'], $coupon_code);
				$sent_count++;
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['sent' => $sent_count]));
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
		$lines = [$store_name, ''];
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
		$lines[] = 'Restore your cart: ' . $restore_url;

		return implode("\n", $lines);
	}

	private function sendMail(string $to, string $subject, string $html, string $plain): bool {
		if (!$this->config->get('config_mail_engine')) {
			return false;
		}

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

			return true;
		} catch (\Throwable $e) {
			return false;
		}
	}
}

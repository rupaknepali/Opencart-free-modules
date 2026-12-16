<?php
/**
 * OrderFollowUp for OpenCart 3.0.5.1: automated cronjob processor and unsubscribe endpoint.
 */
class ControllerExtensionModuleOrderfollowup extends Controller {
	private $route = 'extension/module/orderfollowup';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_orderfollowup;
	}

	private function settings(int $store_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_orderfollowup', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_orderfollowup', 0);
		}

		return array(
			'status'   => (int)($saved['module_orderfollowup_status'] ?? 0),
			'cron_key' => (string)($saved['module_orderfollowup_cron_key'] ?? '')
		);
	}

	public function cron(): void {
		$store_id = max(0, (int)($this->request->get['store_id'] ?? $this->config->get('config_store_id')));
		$key = (string)($this->request->get['key'] ?? '');
		$settings = $this->settings($store_id);

		$json = array('sent' => 0, 'skipped' => 0);

		if (!$settings['status']) {
			$json['error'] = 'OrderFollowUp is disabled.';
		} elseif ($settings['cron_key'] === '' || !hash_equals($settings['cron_key'], $key)) {
			$json['error'] = 'Invalid cron key.';
		} else {
			$this->load->language($this->route);
			$templates = $this->model()->getActiveTemplates($store_id);

			foreach ($templates as $tpl) {
				$orders = $this->model()->getQualifyingOrders($store_id, $tpl);

				foreach ($orders as $order) {
					$email = strtolower(trim((string)$order['email']));
					if ($email === '' || $this->model()->isUnsubscribed($email)) {
						$json['skipped']++;
						continue;
					}

					if ($tpl['product_ids'] && !$this->model()->orderMatchesProducts((int)$order['order_id'], $tpl['product_ids'])) {
						$json['skipped']++;
						continue;
					}

					$lid = (int)$order['language_id'] ?: (int)$this->config->get('config_language_id');
					$desc = $this->model()->getTemplateDescription((int)$tpl['template_id'], $lid);
					if (!$desc || trim((string)$desc['subject']) === '') {
						$json['skipped']++;
						continue;
					}

					$coupon_code = '';
					$discount_text = '';
					$expires = '';
					$coupon_block = '';

					if (in_array($tpl['discount_type'], array('P', 'F'), true) && (float)$tpl['discount'] > 0) {
						$coupon = $this->model()->createCoupon((int)$order['order_id'], (int)$order['customer_id'], $tpl);
						$coupon_code = $coupon['code'];
						$expires = date((string)$this->language->get('date_format_short'), strtotime($coupon['date_end']));
						$discount_text = $tpl['discount_type'] === 'F'
							? $this->currency->format((float)$tpl['discount'], (string)$order['currency_code'], 1.0)
							: rtrim(rtrim(number_format((float)$tpl['discount'], 2, '.', ''), '0'), '.') . '%';
						$coupon_block = sprintf($this->language->get('text_coupon_block'), $discount_text, $coupon_code, $expires);
					}

					$sig = hash_hmac('sha256', $email, $settings['cron_key']);
					$unsub_url = html_entity_decode($this->url->link($this->route . '/unsubscribe', 'store_id=' . $store_id . '&email=' . urlencode($email) . '&sig=' . $sig, true), ENT_QUOTES, 'UTF-8');

					$products_list = $this->model()->getOrderProductNames((int)$order['order_id']);
					$vars = array(
						'{firstname}'       => html_entity_decode((string)$order['firstname'], ENT_QUOTES, 'UTF-8'),
						'{lastname}'        => html_entity_decode((string)$order['lastname'], ENT_QUOTES, 'UTF-8'),
						'{order_id}'        => (string)$order['order_id'],
						'{total}'           => $this->currency->format((float)$order['total'], (string)$order['currency_code'], (float)$order['currency_value']),
						'{products}'        => implode(', ', $products_list),
						'{code}'            => $coupon_code,
						'{discount}'        => $discount_text,
						'{expires}'         => $expires,
						'{coupon_block}'    => $coupon_block,
						'{unsubscribe_url}' => $unsub_url,
						'{store}'           => html_entity_decode((string)$order['store_name'], ENT_QUOTES, 'UTF-8')
					);

					$subject = strtr((string)$desc['subject'], $vars);
					$plain = strtr((string)$desc['message'], $vars) . "\n\n" . sprintf($this->language->get('text_unsubscribe_footer'), $unsub_url);

					$e = function (string $s): string { return htmlspecialchars($s, ENT_QUOTES, 'UTF-8'); };
					$html_vars = array_map($e, $vars);
					if ($coupon_code !== '') {
						$html_vars['{code}'] = '<strong>' . $e($coupon_code) . '</strong>';
					}
					$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;max-width:600px;">';
					$html .= '<p>' . nl2br(strtr($e((string)$desc['message']), $html_vars)) . '</p>';
					$html .= '<p style="font-size:12px;color:#6b7280;margin-top:24px;"><a href="' . $e($unsub_url) . '">' . $e($this->language->get('text_unsubscribe_link')) . '</a></p>';
					$html .= '</div>';

					$this->sendMail($email, $subject, $html, $plain);

					$this->model()->logSent(array(
						'store_id'      => $store_id,
						'order_id'      => (int)$order['order_id'],
						'customer_id'   => (int)$order['customer_id'],
						'customer_name' => trim($order['firstname'] . ' ' . $order['lastname']),
						'email'         => $email,
						'template_id'   => (int)$tpl['template_id'],
						'template_name' => $tpl['name'],
						'subject'       => $subject,
						'message'       => $plain,
						'coupon_code'   => $coupon_code
					));

					$json['sent']++;
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function sendMail(string $to, string $subject, string $html, string $plain): void {
		if (!$this->config->get('config_mail_engine')) {
			return;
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
		} catch (\Throwable $e) {
		}
	}

	public function unsubscribe(): void {
		$this->load->language($this->route);
		$store_id = max(0, (int)($this->request->get['store_id'] ?? $this->config->get('config_store_id')));
		$email = strtolower(trim((string)($this->request->get['email'] ?? '')));
		$sig = (string)($this->request->get['sig'] ?? '');
		$settings = $this->settings($store_id);

		$valid = $email !== '' && $settings['cron_key'] !== '' && hash_equals(hash_hmac('sha256', $email, $settings['cron_key']), $sig);

		if ($valid) {
			$this->model()->unsubscribe($email, $store_id);
		}

		$this->document->setTitle($this->language->get('heading_unsubscribe'));

		$data = array(
			'breadcrumbs'    => array(
				array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home')),
				array('text' => $this->language->get('heading_unsubscribe'), 'href' => $this->url->link($this->route . '/unsubscribe'))
			),
			'heading_title'  => $this->language->get('heading_unsubscribe'),
			'message'        => $valid ? sprintf($this->language->get('text_unsubscribed'), $email) : $this->language->get('error_unsubscribe'),
			'valid'          => $valid,
			'continue'       => $this->url->link('common/home'),
			'column_left'    => $this->load->controller('common/column_left'),
			'column_right'   => $this->load->controller('common/column_right'),
			'content_top'    => $this->load->controller('common/content_top'),
			'content_bottom' => $this->load->controller('common/content_bottom'),
			'footer'         => $this->load->controller('common/footer'),
			'header'         => $this->load->controller('common/header')
		);

		$this->response->setOutput($this->load->view('extension/module/orderfollowup_unsubscribe', $data));
	}
}

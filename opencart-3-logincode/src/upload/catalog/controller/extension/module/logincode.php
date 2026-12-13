<?php
/**
 * Passwordless Login Code for OpenCart 3: customers can log in with a one-time code sent to their email,
 * next to the normal password form.
 */
class ControllerExtensionModuleLogincode extends Controller {
	private function setting(string $key, int $default): int {
		$value = (int)$this->config->get('module_logincode_' . $key);

		return $value > 0 ? $value : $default;
	}

	/**
	 * Event catalog/view/account/login/after: adds the "email me a code" box under the password form.
	 */
	public function html(&$route, &$args, &$output) {
		if (!$this->config->get('module_logincode_status')) {
			return;
		}

		$this->load->language('extension/module/logincode');

		// A token for this browser session, so another site cannot post to send or verify.
		if (empty($this->session->data['logincode_token'])) {
			$this->session->data['logincode_token'] = token(32);
		}

		$data['send'] = html_entity_decode($this->url->link('extension/module/logincode/send', '', true), ENT_QUOTES, 'UTF-8');
		$data['verify'] = html_entity_decode($this->url->link('extension/module/logincode/verify', '', true), ENT_QUOTES, 'UTF-8');
		$data['token'] = $this->session->data['logincode_token'];
		// The login page passes the redirect HTML-encoded for an attribute; the script needs the plain URL.
		$data['redirect'] = html_entity_decode(isset($args['redirect']) ? (string)$args['redirect'] : '', ENT_QUOTES, 'UTF-8');
		$data['length'] = $this->setting('length', 6);
		$data['text_code_help'] = sprintf($this->language->get('text_code_help'), $data['length']);

		$box = $this->load->view('extension/module/logincode', $data);

		// Under the password form (the form that posts to account/login); other themes get the box at the
		// top of the content column.
		if (preg_match('/<form[^>]+action="[^"]*route=account\/login"/', $output, $form, PREG_OFFSET_CAPTURE)) {
			$end = strpos($output, '</form>', $form[0][1]);
		} else {
			$end = false;
		}

		if ($end !== false) {
			$output = substr_replace($output, $box, $end + 7, 0);
		} elseif (preg_match('/<div id="content"[^>]*>/', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $box, $match[0][1] + strlen($match[0][0]), 0);
		}
	}

	private function checkToken(): bool {
		return !empty($this->session->data['logincode_token']) && isset($this->request->post['token']) && hash_equals($this->session->data['logincode_token'], (string)$this->request->post['token']);
	}

	/**
	 * Step 1: email a code. The answer is the same whether or not the email has an account.
	 */
	public function send(): void {
		$this->load->language('extension/module/logincode');

		$json = array();

		$email = trim(html_entity_decode(isset($this->request->post['email']) ? (string)$this->request->post['email'] : '', ENT_QUOTES, 'UTF-8'));

		if (!$this->config->get('module_logincode_status') || !$this->checkToken()) {
			$json['error'] = $this->language->get('error_token');
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || utf8_strlen($email) > 96) {
			$json['error'] = $this->language->get('error_email');
		}

		$this->load->model('extension/module/logincode');

		$model = $this->model_extension_module_logincode;

		$ip = $this->request->server['REMOTE_ADDR'];

		if (!$json && ($model->getTotalByEmail($email, 15) >= $this->setting('email_limit', 3) || $model->getTotalByIp($ip, 60) >= $this->setting('ip_limit', 10))) {
			$json['error'] = $this->language->get('error_limit');
		}

		if (!$json) {
			$minutes = $this->setting('minutes', 10);

			$this->load->model('account/customer');

			$customer_info = $this->model_account_customer->getCustomerByEmail($email);

			if ($customer_info && $customer_info['status']) {
				$length = min(8, max(4, $this->setting('length', 6)));

				$code = str_pad((string)random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);

				$request_id = $model->addRequest((int)$customer_info['customer_id'], $email, $code, $ip, $minutes);

				$model->expireOthers($email, $request_id);

				try {
					$this->mail($customer_info, $code, $minutes);
				} catch (\Throwable $e) {
					// The visitor still sees the usual answer; the admin log shows the failure.
					$model->setStatus($request_id, 'failed');
				}
			} else {
				$model->addRequest(0, $email, '', $ip, $minutes);
			}

			if (mt_rand(1, 50) == 1) {
				$model->deleteOld();
			}

			// The code only works in the browser that asked for it.
			$this->session->data['logincode_email'] = $email;

			$json['success'] = sprintf($this->language->get('text_sent'), htmlspecialchars($email, ENT_QUOTES, 'UTF-8'), $minutes);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Step 2: check the code and log the customer in the same way the password form does.
	 */
	public function verify(): void {
		$this->load->language('extension/module/logincode');

		$json = array();

		$code = preg_replace('/\D/', '', isset($this->request->post['code']) ? (string)$this->request->post['code'] : '');

		$email = isset($this->session->data['logincode_email']) ? (string)$this->session->data['logincode_email'] : '';

		if (!$this->config->get('module_logincode_status') || !$this->checkToken()) {
			$json['error'] = $this->language->get('error_token');
		} elseif ($email === '') {
			$json['error'] = $this->language->get('error_start');
		} elseif ($code === '') {
			$json['error'] = $this->language->get('error_code');
		}

		if (!$json) {
			$this->load->model('extension/module/logincode');

			$model = $this->model_extension_module_logincode;

			$request = $model->getActive($email);

			$attempts = $this->setting('attempts', 5);

			if (!$request) {
				$json['error'] = $this->language->get('error_code');
			} elseif ((int)$request['attempts'] >= $attempts) {
				$model->setStatus((int)$request['request_id'], 'locked');

				$json['error'] = $this->language->get('error_locked');
			} elseif (!password_verify($code, $request['code'])) {
				$model->addAttempt((int)$request['request_id']);

				if ((int)$request['attempts'] + 1 >= $attempts) {
					$model->setStatus((int)$request['request_id'], 'locked');

					$json['error'] = $this->language->get('error_locked');
				} else {
					$json['error'] = $this->language->get('error_code');
				}
			}
		}

		if (!$json) {
			$model->setUsed((int)$request['request_id']);

			$this->load->model('account/customer');

			$customer_info = $this->model_account_customer->getCustomer((int)$request['customer_id']);

			$this->customer->logout();

			if (!$customer_info || !$customer_info['status'] || !$this->customer->login($customer_info['email'], '', true)) {
				$json['error'] = $this->language->get('error_code');
			}
		}

		if (!$json) {
			unset($this->session->data['logincode_email']);

			// The same steps as account/login in OpenCart 3.0.5.1.
			unset($this->session->data['guest']);

			$this->load->model('account/address');

			if ($this->config->get('config_tax_customer') == 'payment') {
				$this->session->data['payment_address'] = $this->model_account_address->getAddress($this->customer->getAddressId());
			}

			if ($this->config->get('config_tax_customer') == 'shipping') {
				$this->session->data['shipping_address'] = $this->model_account_address->getAddress($this->customer->getAddressId());
			}

			if (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
				$this->load->model('account/wishlist');

				foreach ($this->session->data['wishlist'] as $key => $product_id) {
					$this->model_account_wishlist->addWishlist($product_id);

					unset($this->session->data['wishlist'][$key]);
				}
			}

			$this->model_account_customer->deleteLoginAttempts($customer_info['email']);

			$redirect = str_replace('&amp;', '&', isset($this->request->post['redirect']) ? html_entity_decode((string)$this->request->post['redirect'], ENT_QUOTES, 'UTF-8') : '');

			if ($redirect && $redirect != str_replace('&amp;', '&', $this->url->link('account/logout', '', true)) && (strpos($redirect, $this->config->get('config_url')) === 0 || strpos($redirect, (string)$this->config->get('config_ssl')) === 0)) {
				$json['redirect'] = $redirect;
			} else {
				$json['redirect'] = str_replace('&amp;', '&', $this->url->link('account/account', '', true));
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function mail(array $customer_info, string $code, int $minutes): void {
		if (!$this->config->get('config_mail_engine')) {
			throw new \Exception('Mail is switched off.');
		}

		$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

		$data['text_greeting'] = sprintf($this->language->get('mail_greeting'), html_entity_decode($customer_info['firstname'], ENT_QUOTES, 'UTF-8'));
		$data['text_intro'] = sprintf($this->language->get('mail_intro'), $store);
		$data['code'] = $code;
		$data['text_expire'] = sprintf($this->language->get('mail_expire'), $minutes);
		$data['text_ignore'] = $this->language->get('mail_ignore');
		$data['store'] = $store;

		$mail = new Mail($this->config->get('config_mail_engine'));
		$mail->parameter = $this->config->get('config_mail_parameter');
		$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
		$mail->smtp_username = $this->config->get('config_mail_smtp_username');
		$mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
		$mail->smtp_port = $this->config->get('config_mail_smtp_port');
		$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

		$mail->setTo($customer_info['email']);
		$mail->setFrom($this->config->get('config_email'));
		$mail->setSender($store);
		$mail->setSubject(sprintf($this->language->get('mail_subject'), $code, $store));
		$mail->setHtml($this->load->view('extension/module/logincode_mail', $data));
		$mail->setText($data['text_greeting'] . "\n\n" . $data['text_intro'] . "\n\n" . $code . "\n\n" . $data['text_expire'] . "\n" . $data['text_ignore']);
		$mail->send();
	}
}

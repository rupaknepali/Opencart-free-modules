<?php
namespace Opencart\Catalog\Controller\Extension\Logincode\Module;
/**
 * Passwordless Login Code: customers can log in with a one-time code sent to their email, next to the
 * normal password form.
 */
class Logincode extends \Opencart\System\Engine\Controller {
	private function setting(string $key, int $default): int {
		$value = (int)$this->config->get('module_logincode_' . $key);

		return $value > 0 ? $value : $default;
	}

	/**
	 * Event catalog/view/account/login/after: adds the "email me a code" box under the password form.
	 */
	public function html(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_logincode_status')) {
			return;
		}

		$this->load->language('extension/logincode/module/logincode');

		// A token for this browser session, so another site cannot post to send or verify.
		if (empty($this->session->data['logincode_token'])) {
			$this->session->data['logincode_token'] = oc_token(32);
		}

		$language = 'language=' . $this->config->get('config_language');

		$data['send'] = html_entity_decode($this->url->link('extension/logincode/module/logincode.send', $language), ENT_QUOTES, 'UTF-8');
		$data['verify'] = html_entity_decode($this->url->link('extension/logincode/module/logincode.verify', $language), ENT_QUOTES, 'UTF-8');
		$data['token'] = $this->session->data['logincode_token'];
		// The login page passes the redirect HTML-encoded for an attribute; the script needs the plain URL.
		$data['redirect'] = html_entity_decode((string)($args['redirect'] ?? ''), ENT_QUOTES, 'UTF-8');
		$data['length'] = $this->setting('length', 6);
		$data['text_code_help'] = sprintf($this->language->get('text_code_help'), $data['length']);

		$box = $this->load->view('extension/logincode/module/logincode', $data);

		// Under the password form; themes without #form-login get the box at the top of the content column.
		$start = strpos($output, 'id="form-login"');
		$end = $start !== false ? strpos($output, '</form>', $start) : false;

		if ($end !== false) {
			$output = substr_replace($output, $box, $end + 7, 0);
		} elseif (preg_match('/<div id="content"[^>]*>/', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $box, $match[0][1] + strlen($match[0][0]), 0);
		}
	}

	private function checkToken(): bool {
		return !empty($this->session->data['logincode_token']) && hash_equals($this->session->data['logincode_token'], (string)($this->request->post['token'] ?? ''));
	}

	/**
	 * Step 1: email a code. The answer is the same whether or not the email has an account.
	 */
	public function send(): void {
		$this->load->language('extension/logincode/module/logincode');

		$json = [];

		$email = trim(html_entity_decode((string)($this->request->post['email'] ?? ''), ENT_QUOTES, 'UTF-8'));

		if (!$this->config->get('module_logincode_status') || !$this->checkToken()) {
			$json['error'] = $this->language->get('error_token');
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL) || oc_strlen($email) > 96) {
			$json['error'] = $this->language->get('error_email');
		}

		$this->load->model('extension/logincode/module/logincode');

		$model = $this->model_extension_logincode_module_logincode;

		$ip = oc_get_ip();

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
		$this->load->language('extension/logincode/module/logincode');

		$json = [];

		$code = preg_replace('/\D/', '', (string)($this->request->post['code'] ?? ''));

		$email = (string)($this->session->data['logincode_email'] ?? '');

		if (!$this->config->get('module_logincode_status') || !$this->checkToken()) {
			$json['error'] = $this->language->get('error_token');
		} elseif ($email === '') {
			$json['error'] = $this->language->get('error_start');
		} elseif ($code === '') {
			$json['error'] = $this->language->get('error_code');
		}

		if (!$json) {
			$this->load->model('extension/logincode/module/logincode');

			$model = $this->model_extension_logincode_module_logincode;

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
			unset($this->session->data['login_token']);

			// The same session set-up as account/login.login in OpenCart 4.1.0.4.
			$this->session->data['customer'] = [
				'customer_id'       => $customer_info['customer_id'],
				'customer_group_id' => $customer_info['customer_group_id'],
				'firstname'         => $customer_info['firstname'],
				'lastname'          => $customer_info['lastname'],
				'email'             => $customer_info['email'],
				'telephone'         => $customer_info['telephone'],
				'custom_field'      => $customer_info['custom_field']
			];

			unset($this->session->data['order_id']);
			unset($this->session->data['shipping_method']);
			unset($this->session->data['shipping_methods']);
			unset($this->session->data['payment_method']);
			unset($this->session->data['payment_methods']);

			if (isset($this->session->data['wishlist']) && is_array($this->session->data['wishlist'])) {
				$this->load->model('account/wishlist');

				foreach ($this->session->data['wishlist'] as $key => $product_id) {
					$this->model_account_wishlist->addWishlist($this->customer->getId(), $product_id);

					unset($this->session->data['wishlist'][$key]);
				}
			}

			$this->model_account_customer->addLogin($this->customer->getId(), oc_get_ip());

			$this->session->data['customer_token'] = oc_token(26);

			$this->model_account_customer->deleteLoginAttempts($customer_info['email']);

			$redirect = urldecode(html_entity_decode((string)($this->request->post['redirect'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if ($redirect && str_starts_with($redirect, $this->config->get('config_url'))) {
				$json['redirect'] = $redirect . '&customer_token=' . $this->session->data['customer_token'];
			} else {
				$json['redirect'] = $this->url->link('account/account', 'language=' . $this->config->get('config_language') . '&customer_token=' . $this->session->data['customer_token'], true);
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

		$mail_option = [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		];

		$mail = new \Opencart\System\Library\Mail((string)$this->config->get('config_mail_engine'), $mail_option);
		$mail->setTo($customer_info['email']);
		$mail->setFrom((string)$this->config->get('config_email'));
		$mail->setSender($store);
		$mail->setSubject(sprintf($this->language->get('mail_subject'), $code, $store));
		$mail->setHtml($this->load->view('extension/logincode/module/logincode_mail', $data));
		$mail->setText($data['text_greeting'] . "\n\n" . $data['text_intro'] . "\n\n" . $code . "\n\n" . $data['text_expire'] . "\n" . $data['text_ignore']);
		$mail->send();
	}
}

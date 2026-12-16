<?php
namespace Opencart\Catalog\Controller\Extension\Linkedinlogin\Module;
/**
 * LinkedinLogin: OpenID Connect OAuth 2.0 flow, OpenCart customer synchronization,
 * and configurable button placement (layout module + selector auto-injector).
 */
class Linkedinlogin extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/linkedinlogin/module/linkedinlogin';

	private function settings(): array {
		$store_id = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_linkedinlogin', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_linkedinlogin', 0);
		}

		$defaults = [
			'module_linkedinlogin_status'            => 0,
			'module_linkedinlogin_client_id'         => '',
			'module_linkedinlogin_client_secret'     => '',
			'module_linkedinlogin_button_design'     => 'rounded',
			'module_linkedinlogin_position_selector' => '#form-login button[type="submit"]',
			'module_linkedinlogin_position_mode'     => 'after',
			'module_linkedinlogin_pages'             => 'login_checkout',
			'module_linkedinlogin_customer_group_id' => (int)$this->config->get('config_customer_group_id'),
			'module_linkedinlogin_newsletter'        => 0,
			'module_linkedinlogin_redirect'          => 'account/account',
			'module_linkedinlogin_custom_css'        => '',
			'module_linkedinlogin_text'              => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	private function buttonData(array $settings): array {
		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_linkedinlogin_text'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		return [
			'login_url'  => html_entity_decode($this->url->link($this->route . '.login', 'language=' . $this->config->get('config_language')), ENT_QUOTES, 'UTF-8'),
			'design'     => in_array($settings['module_linkedinlogin_button_design'], ['standard', 'metro', 'rounded'], true) ? $settings['module_linkedinlogin_button_design'] : 'rounded',
			'label'      => trim((string)($row['button_label'] ?? 'Sign in with LinkedIn')) ?: 'Sign in with LinkedIn',
			'custom_css' => (string)$settings['module_linkedinlogin_custom_css'],
			'selector'   => (string)$settings['module_linkedinlogin_position_selector'],
			'mode'       => in_array($settings['module_linkedinlogin_position_mode'], ['after', 'before', 'append', 'prepend'], true) ? $settings['module_linkedinlogin_position_mode'] : 'after'
		];
	}

	public function index(): string {
		if ($this->customer->isLogged()) {
			return '';
		}

		$settings = $this->settings();
		if (empty($settings['module_linkedinlogin_status'])) {
			return '';
		}

		$data = $this->buttonData($settings);
		$data['inline'] = true;

		return $this->load->view('extension/linkedinlogin/module/linkedinlogin_button', $data);
	}

	/**
	 * Event: catalog/view/common/footer/after
	 */
	public function renderButton(string &$route, array &$args, string &$output): void {
		if ($this->customer->isLogged()) {
			return;
		}

		$settings = $this->settings();
		if (empty($settings['module_linkedinlogin_status'])) {
			return;
		}

		$current_route = (string)($this->request->get['route'] ?? '');
		if ($settings['module_linkedinlogin_pages'] === 'login_checkout') {
			if (!in_array($current_route, ['account/login', 'checkout/login', 'checkout/checkout'], true)) {
				return;
			}
		}

		$data = $this->buttonData($settings);
		if (trim($data['selector']) === '') {
			return;
		}
		$data['inline'] = false;

		$snippet = $this->load->view('extension/linkedinlogin/module/linkedinlogin_button', $data);

		if (stripos($output, '</body>') !== false) {
			$output = preg_replace('/<\/body>/i', $snippet . '</body>', $output, 1);
		} else {
			$output .= $snippet;
		}
	}

	public function login(): void {
		$this->load->language($this->route);
		$settings = $this->settings();
		$lang_param = 'language=' . $this->config->get('config_language');

		if (empty($settings['module_linkedinlogin_status']) || trim((string)$settings['module_linkedinlogin_client_id']) === '' || trim((string)$settings['module_linkedinlogin_client_secret']) === '') {
			$this->session->data['error'] = $this->language->get('error_not_configured');
			$this->response->redirect($this->url->link('account/login', $lang_param, true));
			return;
		}

		$state = bin2hex(random_bytes(16));
		$this->session->data['linkedinlogin_state'] = $state;
		$redirect_uri = html_entity_decode($this->url->link($this->route . '.callback', $lang_param), ENT_QUOTES, 'UTF-8');

		$query = http_build_query([
			'response_type' => 'code',
			'client_id'     => trim((string)$settings['module_linkedinlogin_client_id']),
			'redirect_uri'  => $redirect_uri,
			'state'         => $state,
			'scope'         => 'openid profile email'
		]);

		$this->response->redirect('https://www.linkedin.com/oauth/v2/authorization?' . $query);
	}

	public function callback(): void {
		$this->load->language($this->route);
		$settings = $this->settings();
		$lang_param = 'language=' . $this->config->get('config_language');

		$code = (string)($this->request->get['code'] ?? '');
		$state = (string)($this->request->get['state'] ?? '');
		$expected = (string)($this->session->data['linkedinlogin_state'] ?? '');
		unset($this->session->data['linkedinlogin_state']);

		if ($code === '' || $state === '' || $expected === '' || !hash_equals($expected, $state)) {
			$this->session->data['error'] = $this->language->get('error_auth');
			$this->response->redirect($this->url->link('account/login', $lang_param, true));
			return;
		}

		$redirect_uri = html_entity_decode($this->url->link($this->route . '.callback', $lang_param), ENT_QUOTES, 'UTF-8');
		$token_res = $this->httpPost('https://www.linkedin.com/oauth/v2/accessToken', [
			'grant_type'    => 'authorization_code',
			'code'          => $code,
			'redirect_uri'  => $redirect_uri,
			'client_id'     => trim((string)$settings['module_linkedinlogin_client_id']),
			'client_secret' => trim((string)$settings['module_linkedinlogin_client_secret'])
		]);

		$access_token = (string)($token_res['access_token'] ?? '');
		if ($access_token === '') {
			$this->session->data['error'] = $this->language->get('error_auth');
			$this->response->redirect($this->url->link('account/login', $lang_param, true));
			return;
		}

		$profile = $this->httpGetJson('https://api.linkedin.com/v2/userinfo', $access_token);
		$email = strtolower(trim((string)($profile['email'] ?? '')));
		if ($email === '') {
			$this->session->data['error'] = $this->language->get('error_email');
			$this->response->redirect($this->url->link('account/login', $lang_param, true));
			return;
		}

		$this->load->model('account/customer');
		$customer_info = $this->model_account_customer->getCustomerByEmail($email);

		if (!$customer_info) {
			$firstname = trim((string)($profile['given_name'] ?? 'LinkedIn'));
			$lastname = trim((string)($profile['family_name'] ?? 'User'));
			$this->model_account_customer->addCustomer([
				'customer_group_id' => (int)$settings['module_linkedinlogin_customer_group_id'],
				'firstname'         => $firstname !== '' ? $firstname : 'LinkedIn',
				'lastname'          => $lastname !== '' ? $lastname : 'User',
				'email'             => $email,
				'telephone'         => '',
				'custom_field'      => [],
				'password'          => bin2hex(random_bytes(16)),
				'newsletter'        => !empty($settings['module_linkedinlogin_newsletter']) ? 1 : 0
			]);
			$customer_info = $this->model_account_customer->getCustomerByEmail($email);
		}

		if ($customer_info && !empty($customer_info['status']) && $this->customer->login($customer_info['email'], '', true)) {
			$this->session->data['customer'] = $customer_info;
			$this->session->data['customer_token'] = oc_token(26);
			$target = $settings['module_linkedinlogin_redirect'] === 'checkout/checkout' ? 'checkout/checkout' : 'account/account';
			$this->response->redirect($this->url->link($target, $lang_param . '&customer_token=' . $this->session->data['customer_token'], true));
			return;
		}

		$this->session->data['error'] = $this->language->get('error_auth');
		$this->response->redirect($this->url->link('account/login', $lang_param, true));
	}

	private function httpPost(string $url, array $fields): array {
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_POST           => true,
			CURLOPT_POSTFIELDS     => http_build_query($fields),
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 12,
			CURLOPT_HTTPHEADER     => ['Content-Type: application/x-www-form-urlencoded']
		]);
		$raw = (string)curl_exec($ch);
		curl_close($ch);

		return json_decode($raw, true) ?: [];
	}

	private function httpGetJson(string $url, string $bearer): array {
		$ch = curl_init($url);
		curl_setopt_array($ch, [
			CURLOPT_RETURNTRANSFER => true,
			CURLOPT_TIMEOUT        => 12,
			CURLOPT_HTTPHEADER     => ['Authorization: Bearer ' . $bearer]
		]);
		$raw = (string)curl_exec($ch);
		curl_close($ch);

		return json_decode($raw, true) ?: [];
	}
}

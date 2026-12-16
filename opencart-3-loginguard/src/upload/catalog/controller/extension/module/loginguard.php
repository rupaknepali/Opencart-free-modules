<?php
/**
 * Login Attempt Limiter for OpenCart 3: the customer login side.
 *
 * OpenCart already limits attempts per email address (Settings > Option > Max Login Attempts). This adds a
 * limit per IP address, which also stops one IP from trying many different email addresses.
 */
class ControllerExtensionModuleLoginguard extends Controller {
	// Set by check() when a locked-out IP posts the form; view() then shows the lockout message.
	private static $blocked = false;

	private function enabled(): bool {
		return $this->config->get('module_loginguard_status') && $this->config->get('module_loginguard_customer_status');
	}

	private function ip(): string {
		$this->load->model('extension/module/loginguard');

		return $this->model_extension_module_loginguard->getIp((string)$this->config->get('module_loginguard_ip_source'));
	}

	/**
	 * Event: catalog/controller/account/login/before. A locked-out IP's POST is turned into a plain page view,
	 * so the password is never checked.
	 */
	public function check(&$route, &$data) {
		if (!$this->enabled() || $this->request->server['REQUEST_METHOD'] != 'POST') {
			return null;
		}

		$ip = $this->ip();

		if ($this->model_extension_module_loginguard->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return null;
		}

		if ($this->model_extension_module_loginguard->getLock('customer', $ip)) {
			self::$blocked = true;

			$this->request->server['REQUEST_METHOD'] = 'GET';
		}

		return null;
	}

	/**
	 * Event: catalog/view/account/login/before. Shows the lockout message.
	 */
	public function view(&$route, &$data) {
		if (!self::$blocked) {
			return null;
		}

		$this->load->language('extension/module/loginguard', 'loginguard');

		$lock = $this->model_extension_module_loginguard->getLock('customer', $this->ip());

		$minutes = $lock ? max(1, (int)ceil($lock['seconds'] / 60)) : (int)$this->config->get('module_loginguard_lockout');

		$data['error_warning'] = sprintf($this->language->get('loginguard')->get('error_locked'), $minutes);

		return null;
	}

	/**
	 * Event: catalog/controller/account/login/after. Runs only when the login failed (a successful login
	 * redirects before this point). Counts the failure and locks the IP at the limit. OpenCart 3's router passes
	 * only ($route, $output) to controller after-events.
	 */
	public function record(&$route, &$output = null, &$unused = null) {
		if (self::$blocked || !$this->enabled() || $this->request->server['REQUEST_METHOD'] != 'POST' || $this->customer->isLogged()) {
			return null;
		}

		$ip = $this->ip();
		$model = $this->model_extension_module_loginguard;

		if ($model->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return null;
		}

		$email = html_entity_decode(isset($this->request->post['email']) ? (string)$this->request->post['email'] : '', ENT_QUOTES, 'UTF-8');
		$limit = (int)$this->config->get('module_loginguard_customer_attempts');
		$minutes = (int)$this->config->get('module_loginguard_lockout');

		$total = $model->addAttempt('customer', $ip, $email, (int)$this->config->get('module_loginguard_window'));

		if ($total < $limit) {
			return null;
		}

		$model->addLock('customer', $ip, $email, $total, $minutes);

		$this->load->language('extension/module/loginguard', 'loginguard');

		$language = $this->language->get('loginguard');

		// The page is already rendered with the core error; swap in the lockout message.
		$this->response->setOutput(str_replace($this->language->get('error_login'), sprintf($language->get('error_locked'), $minutes), $this->response->getOutput()));

		if ($this->config->get('module_loginguard_alert')) {
			$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

			$subject = sprintf($language->get('text_mail_subject'), $store, $language->get('text_area_customer'), $ip);

			$html = sprintf($language->get('text_mail_body'),
				htmlspecialchars($language->get('text_area_customer'), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($email, ENT_QUOTES, 'UTF-8'),
				$total,
				$minutes,
				htmlspecialchars(isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '', ENT_QUOTES, 'UTF-8')
			);

			$model->sendAlert(array('ip' => $ip), $subject, $html);
		}

		return null;
	}

	/**
	 * Event: catalog/model/account/customer/deleteLoginAttempts/after. OpenCart calls this after a
	 * successful login, so the IP starts with a clean count.
	 */
	public function success(&$route, &$args, &$output) {
		if ($this->enabled()) {
			$this->model_extension_module_loginguard->clearAttempts('customer', $this->ip());
		}

		return null;
	}
}

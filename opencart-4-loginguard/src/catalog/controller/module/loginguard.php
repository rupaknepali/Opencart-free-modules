<?php
namespace Opencart\Catalog\Controller\Extension\Loginguard\Module;
/**
 * Login Attempt Limiter: the customer login side.
 *
 * OpenCart already limits attempts per email address (Settings > Option > Max Login Attempts). This adds a
 * limit per IP address, which also stops one IP from trying many different email addresses.
 */
class Loginguard extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/loginguard/module/loginguard';

	// Set by check() when the request was swapped to blocked(), so record() leaves it alone.
	private static bool $blocked = false;

	private function enabled(): bool {
		return $this->config->get('module_loginguard_status') && $this->config->get('module_loginguard_customer_status');
	}

	/**
	 * Event: catalog/controller/account/login.login/before. Sends a locked-out IP to blocked() instead.
	 */
	public function check(string &$route, array &$args): void {
		if (!$this->enabled()) {
			return;
		}

		$this->load->model('extension/loginguard/module/loginguard');

		$ip = $this->model_extension_loginguard_module_loginguard->getIp((string)$this->config->get('module_loginguard_ip_source'));

		if ($this->model_extension_loginguard_module_loginguard->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return;
		}

		if ($this->model_extension_loginguard_module_loginguard->getLock('customer', $ip)) {
			self::$blocked = true;

			$route = $this->route . '.blocked';
		}
	}

	/**
	 * The answer a locked-out IP gets. The password is never checked.
	 */
	public function blocked(): void {
		$json = [];

		if (self::$blocked) {
			$this->load->language($this->route);
			$this->load->model('extension/loginguard/module/loginguard');

			$ip = $this->model_extension_loginguard_module_loginguard->getIp((string)$this->config->get('module_loginguard_ip_source'));
			$lock = $this->model_extension_loginguard_module_loginguard->getLock('customer', $ip);

			$json['error']['warning'] = sprintf($this->language->get('error_locked'), max(1, (int)ceil(($lock['seconds'] ?? 60) / 60)));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: catalog/controller/account/login.login/after. Counts a failure, locks the IP at the limit.
	 */
	public function record(string &$route, array &$args, mixed &$output): void {
		if (self::$blocked || !$this->enabled()) {
			return;
		}

		$this->load->model('extension/loginguard/module/loginguard');

		$model = $this->model_extension_loginguard_module_loginguard;

		$ip = $model->getIp((string)$this->config->get('module_loginguard_ip_source'));

		if ($model->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return;
		}

		$json = json_decode((string)$this->response->getOutput(), true);

		if (!is_array($json)) {
			return;
		}

		if ($this->customer->isLogged() && empty($json['error'])) {
			$model->clearAttempts('customer', $ip);

			return;
		}

		if (empty($json['error'])) {
			return;
		}

		$email = html_entity_decode((string)($this->request->post['email'] ?? ''), ENT_QUOTES, 'UTF-8');
		$limit = (int)$this->config->get('module_loginguard_customer_attempts');
		$minutes = (int)$this->config->get('module_loginguard_lockout');

		$total = $model->addAttempt('customer', $ip, $email, (int)$this->config->get('module_loginguard_window'));

		if ($total < $limit) {
			return;
		}

		$model->addLock('customer', $ip, $email, $total, $minutes);

		$this->load->language($this->route);

		$json['error'] = ['warning' => sprintf($this->language->get('error_locked'), $minutes)];

		$this->response->setOutput(json_encode($json));

		if ($this->config->get('module_loginguard_alert')) {
			$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

			$subject = sprintf($this->language->get('text_mail_subject'), $store, $this->language->get('text_area_customer'), $ip);

			$html = sprintf($this->language->get('text_mail_body'),
				htmlspecialchars($this->language->get('text_area_customer'), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($email, ENT_QUOTES, 'UTF-8'),
				$total,
				$minutes,
				htmlspecialchars((string)($this->request->server['HTTP_USER_AGENT'] ?? ''), ENT_QUOTES, 'UTF-8')
			);

			$model->sendAlert(['ip' => $ip], $subject, $html);
		}
	}
}

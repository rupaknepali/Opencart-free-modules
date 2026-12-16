<?php
namespace Opencart\Admin\Controller\Extension\Loginguard\Module;
/**
 * Login Attempt Limiter: locks an IP out of the admin login (and the customer login) after too many failed
 * attempts, emails the store owner, and lists the lockouts so you can lift one early.
 */
class Loginguard extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/loginguard/module/loginguard';

	// Set by check() when the request was swapped to blocked(), so record() leaves it alone.
	private static bool $blocked = false;

	private function defaults(): array {
		return [
			'module_loginguard_status'            => 0,
			'module_loginguard_ip_source'         => 'remote',
			'module_loginguard_admin_status'      => 1,
			'module_loginguard_admin_attempts'    => 5,
			'module_loginguard_customer_status'   => 1,
			'module_loginguard_customer_attempts' => 10,
			'module_loginguard_window'            => 15,
			'module_loginguard_lockout'           => 30,
			'module_loginguard_whitelist'         => '',
			'module_loginguard_alert'             => 1,
			'module_loginguard_alert_email'       => ''
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_loginguard');

		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['unlock'] = html_entity_decode($this->url->link($this->route . '.unlock', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$this->load->model('extension/loginguard/module/loginguard');

		$data['your_ip'] = $this->model_extension_loginguard_module_loginguard->getIp((string)$data['module_loginguard_ip_source']);
		$data['remote_addr'] = (string)($this->request->server['REMOTE_ADDR'] ?? '');

		$data['locks'] = [];

		foreach ($this->model_extension_loginguard_module_loginguard->getLocks() as $lock) {
			$data['locks'][] = [
				'lock_id'  => $lock['lock_id'],
				'area'     => $this->language->get('text_area_' . $lock['area']),
				'ip'       => $lock['ip'],
				'username' => $lock['username'],
				'attempts' => $lock['attempts'],
				'until'    => date($this->language->get('datetime_format'), strtotime($lock['date_until'])),
				'active'   => (bool)$lock['active']
			];
		}

		$data['attempts'] = [];

		foreach ($this->model_extension_loginguard_module_loginguard->getAttempts(30) as $attempt) {
			$data['attempts'][] = [
				'area'     => $this->language->get('text_area_' . $attempt['area']),
				'ip'       => $attempt['ip'],
				'username' => $attempt['username'],
				'date'     => date($this->language->get('datetime_format'), strtotime($attempt['date_added']))
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$numbers = [
			'admin_attempts'    => [2, 100],
			'customer_attempts' => [2, 100],
			'window'            => [1, 1440],
			'lockout'           => [1, 10080]
		];

		foreach ($numbers as $key => [$min, $max]) {
			$value = (int)($post['module_loginguard_' . $key] ?? 0);

			if ($value < $min || $value > $max) {
				$json['error'][str_replace('_', '-', $key)] = sprintf($this->language->get('error_range'), $min, $max);
			}
		}

		$whitelist = trim((string)($post['module_loginguard_whitelist'] ?? ''));

		foreach (preg_split('/[\s,]+/', $whitelist, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			$ip = explode('/', $entry)[0];

			if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
				$json['error']['whitelist'] = sprintf($this->language->get('error_whitelist'), htmlspecialchars($entry, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		$email = trim((string)($post['module_loginguard_alert_email'] ?? ''));

		if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error']['alert-email'] = $this->language->get('error_email');
		}

		if (!$json) {
			$source = (string)($post['module_loginguard_ip_source'] ?? 'remote');

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_loginguard', [
				'module_loginguard_status'            => (int)!empty($post['module_loginguard_status']),
				'module_loginguard_ip_source'         => in_array($source, ['remote', 'cloudflare', 'forwarded']) ? $source : 'remote',
				'module_loginguard_admin_status'      => (int)!empty($post['module_loginguard_admin_status']),
				'module_loginguard_admin_attempts'    => (int)$post['module_loginguard_admin_attempts'],
				'module_loginguard_customer_status'   => (int)!empty($post['module_loginguard_customer_status']),
				'module_loginguard_customer_attempts' => (int)$post['module_loginguard_customer_attempts'],
				'module_loginguard_window'            => (int)$post['module_loginguard_window'],
				'module_loginguard_lockout'           => (int)$post['module_loginguard_lockout'],
				'module_loginguard_whitelist'         => mb_substr($whitelist, 0, 2000),
				'module_loginguard_alert'             => (int)!empty($post['module_loginguard_alert']),
				'module_loginguard_alert_email'       => $email
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function unlock(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/loginguard/module/loginguard');

			$this->model_extension_loginguard_module_loginguard->unlock((int)($this->request->get['lock_id'] ?? 0));

			$json['success'] = $this->language->get('text_unlocked');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: admin/controller/common/login.login/before. Sends a locked-out IP to blocked() instead.
	 */
	public function check(string &$route, array &$args): void {
		if (!$this->config->get('module_loginguard_status') || !$this->config->get('module_loginguard_admin_status')) {
			return;
		}

		$this->load->model('extension/loginguard/module/loginguard');

		$ip = $this->model_extension_loginguard_module_loginguard->getIp((string)$this->config->get('module_loginguard_ip_source'));

		if ($this->model_extension_loginguard_module_loginguard->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return;
		}

		if ($this->model_extension_loginguard_module_loginguard->getLock('admin', $ip)) {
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
			$lock = $this->model_extension_loginguard_module_loginguard->getLock('admin', $ip);

			$json['error'] = sprintf($this->language->get('error_locked'), max(1, (int)ceil(($lock['seconds'] ?? 60) / 60)));
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: admin/controller/common/login.login/after. Counts a failure, locks the IP at the limit.
	 */
	public function record(string &$route, array &$args, mixed &$output): void {
		if (self::$blocked || !$this->config->get('module_loginguard_status') || !$this->config->get('module_loginguard_admin_status')) {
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

		if ($this->user->isLogged() && empty($json['error'])) {
			$model->clearAttempts('admin', $ip);

			return;
		}

		if (empty($json['error'])) {
			return;
		}

		$username = html_entity_decode((string)($this->request->post['username'] ?? ''), ENT_QUOTES, 'UTF-8');
		$limit = (int)$this->config->get('module_loginguard_admin_attempts');
		$minutes = (int)$this->config->get('module_loginguard_lockout');

		$total = $model->addAttempt('admin', $ip, $username, (int)$this->config->get('module_loginguard_window'));

		if ($total < $limit) {
			return;
		}

		$model->addLock('admin', $ip, $username, $total, $minutes);

		$this->load->language($this->route);

		$json['error'] = sprintf($this->language->get('error_locked'), $minutes);

		$this->response->setOutput(json_encode($json));

		if ($this->config->get('module_loginguard_alert')) {
			$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

			$subject = sprintf($this->language->get('text_mail_subject'), $store, $this->language->get('text_admin'), $ip);

			$html = sprintf($this->language->get('text_mail_body'),
				htmlspecialchars($this->language->get('text_admin'), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
				$total,
				$minutes,
				htmlspecialchars((string)($this->request->server['HTTP_USER_AGENT'] ?? ''), ENT_QUOTES, 'UTF-8')
			);

			$model->sendAlert(['ip' => $ip], $subject, $html);
		}
	}

	public function install(): void {
		$this->load->model('extension/loginguard/module/loginguard');

		$this->model_extension_loginguard_module_loginguard->install();

		$this->load->model('setting/event');

		$events = [
			['loginguard_admin_check', 'admin/controller/common/login.login/before', 'check', 'Login Attempt Limiter: refuse locked-out IPs at the admin login'],
			['loginguard_admin_record', 'admin/controller/common/login.login/after', 'record', 'Login Attempt Limiter: count failed admin logins'],
			['loginguard_customer_check', 'catalog/controller/account/login.login/before', 'check', 'Login Attempt Limiter: refuse locked-out IPs at the customer login'],
			['loginguard_customer_record', 'catalog/controller/account/login.login/after', 'record', 'Login Attempt Limiter: count failed customer logins']
		];

		foreach ($events as [$code, $trigger, $method, $description]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent(['code' => $code, 'description' => $description, 'trigger' => $trigger, 'action' => $this->route . '.' . $method, 'status' => 1, 'sort_order' => 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/loginguard/module/loginguard');

		$this->model_extension_loginguard_module_loginguard->uninstall();

		$this->load->model('setting/event');

		foreach (['loginguard_admin_check', 'loginguard_admin_record', 'loginguard_customer_check', 'loginguard_customer_record'] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

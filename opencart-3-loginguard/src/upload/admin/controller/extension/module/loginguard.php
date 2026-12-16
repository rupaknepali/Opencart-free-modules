<?php
/**
 * Login Attempt Limiter for OpenCart 3: locks an IP out of the admin login (and the customer login) after too
 * many failed attempts, emails the store owner, and lists the lockouts so you can lift one early.
 */
class ControllerExtensionModuleLoginguard extends Controller {
	private $error = array();

	// Set by check() when a locked-out IP posts the login form; view() then shows the lockout message.
	private static $blocked = false;

	private function defaults(): array {
		return array(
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
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_loginguard');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/loginguard');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$source = isset($post['module_loginguard_ip_source']) ? (string)$post['module_loginguard_ip_source'] : 'remote';

			$this->model_setting_setting->editSetting('module_loginguard', array(
				'module_loginguard_status'            => (int)!empty($post['module_loginguard_status']),
				'module_loginguard_ip_source'         => in_array($source, array('remote', 'cloudflare', 'forwarded')) ? $source : 'remote',
				'module_loginguard_admin_status'      => (int)!empty($post['module_loginguard_admin_status']),
				'module_loginguard_admin_attempts'    => (int)$post['module_loginguard_admin_attempts'],
				'module_loginguard_customer_status'   => (int)!empty($post['module_loginguard_customer_status']),
				'module_loginguard_customer_attempts' => (int)$post['module_loginguard_customer_attempts'],
				'module_loginguard_window'            => (int)$post['module_loginguard_window'],
				'module_loginguard_lockout'           => (int)$post['module_loginguard_lockout'],
				'module_loginguard_whitelist'         => utf8_substr(trim((string)$post['module_loginguard_whitelist']), 0, 2000),
				'module_loginguard_alert'             => (int)!empty($post['module_loginguard_alert']),
				'module_loginguard_alert_email'       => trim((string)$post['module_loginguard_alert_email'])
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/loginguard', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/loginguard', $token, true))
		);

		foreach (array('warning', 'admin_attempts', 'customer_attempts', 'window', 'lockout', 'whitelist', 'alert_email') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/loginguard', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults()) as $key) {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			}
		}

		$this->load->model('extension/module/loginguard');

		$data['text_your_ip'] = sprintf($this->language->get('text_your_ip'), htmlspecialchars($this->model_extension_module_loginguard->getIp((string)$data['module_loginguard_ip_source']), ENT_QUOTES, 'UTF-8'), htmlspecialchars(isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '', ENT_QUOTES, 'UTF-8'));

		$data['locks'] = array();

		foreach ($this->model_extension_module_loginguard->getLocks() as $lock) {
			$data['locks'][] = array(
				'area'     => $this->language->get('text_area_' . $lock['area']),
				'ip'       => $lock['ip'],
				'username' => $lock['username'],
				'attempts' => $lock['attempts'],
				'until'    => date($this->language->get('datetime_format'), strtotime($lock['date_until'])),
				'active'   => (bool)$lock['active'],
				'unlock'   => $this->url->link('extension/module/loginguard/unlock', $token . '&lock_id=' . $lock['lock_id'], true)
			);
		}

		$data['attempts'] = array();

		foreach ($this->model_extension_module_loginguard->getAttempts(30) as $attempt) {
			$data['attempts'][] = array(
				'area'     => $this->language->get('text_area_' . $attempt['area']),
				'ip'       => $attempt['ip'],
				'username' => $attempt['username'],
				'date'     => date($this->language->get('datetime_format'), strtotime($attempt['date_added']))
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/loginguard', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/loginguard')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$numbers = array(
			'admin_attempts'    => array(2, 100),
			'customer_attempts' => array(2, 100),
			'window'            => array(1, 1440),
			'lockout'           => array(1, 10080)
		);

		foreach ($numbers as $key => $range) {
			$value = isset($post['module_loginguard_' . $key]) ? (int)$post['module_loginguard_' . $key] : 0;

			if ($value < $range[0] || $value > $range[1]) {
				$this->error[$key] = sprintf($this->language->get('error_range'), $range[0], $range[1]);
			}
		}

		$whitelist = isset($post['module_loginguard_whitelist']) ? (string)$post['module_loginguard_whitelist'] : '';

		foreach (preg_split('/[\s,]+/', $whitelist, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
			$ip = explode('/', $entry)[0];

			if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
				$this->error['whitelist'] = sprintf($this->language->get('error_whitelist'), htmlspecialchars($entry, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		$email = isset($post['module_loginguard_alert_email']) ? trim((string)$post['module_loginguard_alert_email']) : '';

		if ($email !== '' && !filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$this->error['alert_email'] = $this->language->get('error_email');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function unlock(): void {
		$this->load->language('extension/module/loginguard');

		if ($this->user->hasPermission('modify', 'extension/module/loginguard')) {
			$this->load->model('extension/module/loginguard');

			$this->model_extension_module_loginguard->unlock(isset($this->request->get['lock_id']) ? (int)$this->request->get['lock_id'] : 0);

			$this->session->data['success'] = $this->language->get('text_unlocked');
		}

		$this->response->redirect($this->url->link('extension/module/loginguard', 'user_token=' . $this->session->data['user_token'], true));
	}

	private function enabled(): bool {
		return $this->config->get('module_loginguard_status') && $this->config->get('module_loginguard_admin_status');
	}

	private function ip(): string {
		$this->load->model('extension/module/loginguard');

		return $this->model_extension_module_loginguard->getIp((string)$this->config->get('module_loginguard_ip_source'));
	}

	/**
	 * Event: admin/controller/common/login/before. A locked-out IP's POST is turned into a plain page view,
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

		if ($this->model_extension_module_loginguard->getLock('admin', $ip)) {
			self::$blocked = true;

			$this->request->server['REQUEST_METHOD'] = 'GET';
		}

		return null;
	}

	/**
	 * Event: admin/view/common/login/before. Shows the lockout message.
	 */
	public function view(&$route, &$data) {
		if (!self::$blocked) {
			return null;
		}

		$this->load->language('extension/module/loginguard', 'loginguard');

		$lock = $this->model_extension_module_loginguard->getLock('admin', $this->ip());

		$minutes = $lock ? max(1, (int)ceil($lock['seconds'] / 60)) : (int)$this->config->get('module_loginguard_lockout');

		$data['error_warning'] = sprintf($this->language->get('loginguard')->get('error_locked'), $minutes);

		return null;
	}

	/**
	 * Event: admin/controller/common/login/after. Runs only when the login failed (a successful login
	 * redirects before this point). Counts the failure and locks the IP at the limit. OpenCart 3's router passes
	 * only ($route, $output) to controller after-events.
	 */
	public function record(&$route, &$output = null, &$unused = null) {
		if (self::$blocked || !$this->enabled() || $this->request->server['REQUEST_METHOD'] != 'POST' || $this->user->isLogged()) {
			return null;
		}

		$ip = $this->ip();
		$model = $this->model_extension_module_loginguard;

		if ($model->isWhitelisted($ip, (string)$this->config->get('module_loginguard_whitelist'))) {
			return null;
		}

		$username = html_entity_decode(isset($this->request->post['username']) ? (string)$this->request->post['username'] : '', ENT_QUOTES, 'UTF-8');
		$limit = (int)$this->config->get('module_loginguard_admin_attempts');
		$minutes = (int)$this->config->get('module_loginguard_lockout');

		$total = $model->addAttempt('admin', $ip, $username, (int)$this->config->get('module_loginguard_window'));

		if ($total < $limit) {
			return null;
		}

		$model->addLock('admin', $ip, $username, $total, $minutes);

		$this->load->language('extension/module/loginguard', 'loginguard');

		$language = $this->language->get('loginguard');

		// The page is already rendered with the core error; swap in the lockout message.
		$this->response->setOutput(str_replace($this->language->get('error_login'), sprintf($language->get('error_locked'), $minutes), $this->response->getOutput()));

		if ($this->config->get('module_loginguard_alert')) {
			$store = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');

			$subject = sprintf($language->get('text_mail_subject'), $store, $language->get('text_admin'), $ip);

			$html = sprintf($language->get('text_mail_body'),
				htmlspecialchars($language->get('text_admin'), ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($ip, ENT_QUOTES, 'UTF-8'),
				htmlspecialchars($username, ENT_QUOTES, 'UTF-8'),
				$total,
				$minutes,
				htmlspecialchars(isset($this->request->server['HTTP_USER_AGENT']) ? (string)$this->request->server['HTTP_USER_AGENT'] : '', ENT_QUOTES, 'UTF-8')
			);

			$model->sendAlert(array('ip' => $ip), $subject, $html);
		}

		return null;
	}

	/**
	 * Event: admin/model/user/user/deleteLoginAttempts/after. OpenCart calls this after a successful admin
	 * login, so the IP starts with a clean count.
	 */
	public function success(&$route, &$args, &$output) {
		if ($this->enabled()) {
			$this->model_extension_module_loginguard->clearAttempts('admin', $this->ip());
		}

		return null;
	}

	private function events(): array {
		return array(
			'loginguard_admin_check'      => array('admin/controller/common/login/before', 'check'),
			'loginguard_admin_view'       => array('admin/view/common/login/before', 'view'),
			'loginguard_admin_record'     => array('admin/controller/common/login/after', 'record'),
			'loginguard_admin_success'    => array('admin/model/user/user/deleteLoginAttempts/after', 'success'),
			'loginguard_customer_check'   => array('catalog/controller/account/login/before', 'check'),
			'loginguard_customer_view'    => array('catalog/view/account/login/before', 'view'),
			'loginguard_customer_record'  => array('catalog/controller/account/login/after', 'record'),
			'loginguard_customer_success' => array('catalog/model/account/customer/deleteLoginAttempts/after', 'success')
		);
	}

	public function install(): void {
		$this->load->model('extension/module/loginguard');

		$this->model_extension_module_loginguard->install();

		$this->load->model('setting/event');

		foreach ($this->events() as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], 'extension/module/loginguard/' . $event[1]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/module/loginguard');

		$this->model_extension_module_loginguard->uninstall();

		$this->load->model('setting/event');

		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

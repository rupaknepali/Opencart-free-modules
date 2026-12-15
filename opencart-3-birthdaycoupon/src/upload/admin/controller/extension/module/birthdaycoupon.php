<?php
/**
 * Birthday Coupons for OpenCart 3: settings, upcoming birthdays, the sent log, Run now and a test email.
 */
class ControllerExtensionModuleBirthdaycoupon extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_birthdaycoupon_status'         => 0,
			'module_birthdaycoupon_field'          => 0,
			'module_birthdaycoupon_type'           => 'P',
			'module_birthdaycoupon_discount'       => 10,
			'module_birthdaycoupon_total'          => 0,
			'module_birthdaycoupon_shipping'       => 0,
			'module_birthdaycoupon_days'           => 30,
			'module_birthdaycoupon_before'         => 0,
			'module_birthdaycoupon_newsletter'     => 1,
			'module_birthdaycoupon_customer_group' => array(),
			'module_birthdaycoupon_prefix'         => 'BDAY-',
			'module_birthdaycoupon_auto'           => 1,
			'module_birthdaycoupon_mail'           => array(),
			'module_birthdaycoupon_key'            => ''
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_birthdaycoupon');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		if ($data['module_birthdaycoupon_key'] === '') {
			$data['module_birthdaycoupon_key'] = bin2hex(random_bytes(12));
		}

		// Starting texts for every language that has none yet.
		$this->load->language('extension/module/birthdaycoupon');

		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if (empty($data['module_birthdaycoupon_mail'][$language['language_id']]['subject'])) {
				$data['module_birthdaycoupon_mail'][$language['language_id']] = array(
					'subject' => $this->language->get('default_subject'),
					'message' => $this->language->get('default_message'),
					'button'  => $this->language->get('default_button')
				);
			}
		}

		return $data;
	}

	private function library(array $setting): Birthdaycoupon {
		return new Birthdaycoupon($this->registry, $setting, HTTP_CATALOG);
	}

	public function index(): void {
		$this->load->language('extension/module/birthdaycoupon');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$post = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			list($settings, $this->error) = $this->form($this->request->post);

			if (!$this->user->hasPermission('modify', 'extension/module/birthdaycoupon')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			if (!$this->error) {
				$this->load->model('setting/setting');

				$this->model_setting_setting->editSetting('module_birthdaycoupon', $settings);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('extension/module/birthdaycoupon', $token, true));
			}

			if (!isset($this->error['warning'])) {
				$this->error['warning'] = $this->language->get('error_warning');
			}

			// After a failed save, show what was entered.
			$post = $settings;
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/birthdaycoupon', $token, true))
		);

		foreach (array('warning', 'field', 'discount', 'total', 'days', 'before', 'prefix') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		$data['error_subject'] = isset($this->error['subject']) ? $this->error['subject'] : array();
		$data['error_message'] = isset($this->error['message']) ? $this->error['message'] : array();

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/birthdaycoupon', $token, true);
		$data['run'] = html_entity_decode($this->url->link('extension/module/birthdaycoupon/run', $token, true), ENT_QUOTES, 'UTF-8');
		$data['test'] = html_entity_decode($this->url->link('extension/module/birthdaycoupon/test', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete'] = html_entity_decode($this->url->link('extension/module/birthdaycoupon/delete', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['custom_field_link'] = $this->url->link('customer/custom_field', $token, true);

		$setting = $this->setting();

		$data += $post ? $post : $setting;

		$data['module_birthdaycoupon_customer_group'] = array_map('intval', (array)$data['module_birthdaycoupon_customer_group']);

		$data['cron'] = HTTP_CATALOG . 'index.php?route=extension/module/birthdaycoupon/run&key=' . $setting['module_birthdaycoupon_key'];

		$this->load->model('extension/module/birthdaycoupon');

		$model = $this->model_extension_module_birthdaycoupon;

		$data['fields'] = $model->getDateFields();

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$last = $model->getLastRun();

		$data['last_run'] = $last ? date($this->language->get('datetime_format'), $last) : $this->language->get('text_never');

		$library = $this->library($setting);

		$today = date('Y-m-d');

		$data['totals'] = $library->getTotals();

		$data['upcoming'] = array();

		foreach (array_slice($library->getUpcoming($today, 30), 0, 50) as $customer) {
			$data['upcoming'][] = array(
				'name'     => $customer['firstname'] . ' ' . $customer['lastname'],
				'email'    => $customer['email'],
				'href'     => $this->url->link('customer/customer/edit', $token . '&customer_id=' . $customer['customer_id'], true),
				'birthday' => date($this->language->get('date_format_short'), strtotime($customer['birthday'])),
				'in'       => $customer['in'] == 0 ? $this->language->get('text_today') : sprintf($this->language->get('text_in_days'), $customer['in']),
				'sent'     => $customer['sent']
			);
		}

		$data['logs'] = array();

		foreach ($model->getLogs() as $log) {
			$name = trim($log['firstname'] . ' ' . $log['lastname']);

			$data['logs'][] = array(
				'log_id'  => $log['log_id'],
				'date'    => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'name'    => $name !== '' ? $name : $log['email'],
				'href'    => $this->url->link('customer/customer/edit', $token . '&customer_id=' . $log['customer_id'], true),
				'code'    => $log['code'],
				'coupon'  => $log['coupon_id'] ? $this->url->link('marketing/coupon/edit', $token . '&coupon_id=' . $log['coupon_id'], true) : '',
				'success' => (bool)$log['success'],
				'used'    => (int)$log['used'],
				'error'   => $log['error']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/birthdaycoupon', $data));
	}

	/**
	 * Reads and checks the form. Returns [settings, errors].
	 */
	private function form(array $post): array {
		$error = array();

		$this->load->model('extension/module/birthdaycoupon');

		$value = function (string $key, $default = '') use ($post) {
			return isset($post['module_birthdaycoupon_' . $key]) ? $post['module_birthdaycoupon_' . $key] : $default;
		};

		$field = (int)$value('field', 0);

		if (!in_array($field, array_map('intval', array_column($this->model_extension_module_birthdaycoupon->getDateFields(), 'custom_field_id')))) {
			$error['field'] = $this->language->get('error_field');
		}

		$type = $value('type', 'P') == 'F' ? 'F' : 'P';
		$discount = (float)$value('discount', 0);

		if ($discount <= 0 || ($type == 'P' && $discount > 100)) {
			$error['discount'] = $this->language->get('error_discount');
		}

		$total = (float)$value('total', 0);

		if ($total < 0) {
			$error['total'] = $this->language->get('error_total');
		}

		$days = (int)$value('days', 0);

		if ($days < 1 || $days > 365) {
			$error['days'] = $this->language->get('error_days');
		}

		$before = (int)$value('before', 0);

		if ($before < 0 || $before > 60) {
			$error['before'] = $this->language->get('error_before');
		}

		$prefix = strtoupper(trim(html_entity_decode((string)$value('prefix'), ENT_QUOTES, 'UTF-8')));

		if (!preg_match('/^[A-Z0-9-]{0,12}$/', $prefix)) {
			$error['prefix'] = $this->language->get('error_prefix');
		}

		$mail = array();

		$texts = (array)$value('mail', array());

		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$id = $language['language_id'];

			$text = isset($texts[$id]) ? (array)$texts[$id] : array();

			$mail[$id] = array();

			foreach (array('subject', 'message', 'button') as $key) {
				$mail[$id][$key] = trim(html_entity_decode(isset($text[$key]) ? (string)$text[$key] : '', ENT_QUOTES, 'UTF-8'));
			}

			if ($mail[$id]['subject'] === '' || mb_strlen($mail[$id]['subject']) > 200) {
				$error['subject'][$id] = $this->language->get('error_subject');
			}

			if (strpos($mail[$id]['message'], '{code}') === false) {
				$error['message'][$id] = $this->language->get('error_message');
			}
		}

		$key = (string)$value('key');

		if (!preg_match('/^[a-f0-9]{24}$/', $key)) {
			$key = bin2hex(random_bytes(12));
		}

		$settings = array(
			'module_birthdaycoupon_status'         => (int)!empty($post['module_birthdaycoupon_status']),
			'module_birthdaycoupon_field'          => $field,
			'module_birthdaycoupon_type'           => $type,
			'module_birthdaycoupon_discount'       => $discount,
			'module_birthdaycoupon_total'          => $total,
			'module_birthdaycoupon_shipping'       => (int)!empty($post['module_birthdaycoupon_shipping']),
			'module_birthdaycoupon_days'           => $days,
			'module_birthdaycoupon_before'         => $before,
			'module_birthdaycoupon_newsletter'     => (int)!empty($post['module_birthdaycoupon_newsletter']),
			'module_birthdaycoupon_customer_group' => array_values(array_filter(array_map('intval', (array)$value('customer_group', array())))),
			'module_birthdaycoupon_prefix'         => $prefix,
			'module_birthdaycoupon_auto'           => (int)!empty($post['module_birthdaycoupon_auto']),
			'module_birthdaycoupon_mail'           => $mail,
			'module_birthdaycoupon_key'            => $key
		);

		return array($settings, $error);
	}

	/**
	 * Run now: sends the coupons that are due today with the saved settings.
	 */
	public function run(): void {
		$this->load->language('extension/module/birthdaycoupon');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/birthdaycoupon')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$setting = $this->setting();

			if (!$setting['module_birthdaycoupon_status']) {
				$json['error'] = $this->language->get('error_disabled');
			} else {
				$this->load->model('extension/module/birthdaycoupon');

				$this->model_extension_module_birthdaycoupon->setLastRun();

				$result = $this->library($setting)->run(date('Y-m-d'));

				$json['success'] = sprintf($this->language->get('text_run'), $result['sent'], $result['failed']);

				if ($result['errors']) {
					$json['success'] .= '<br/>' . implode('<br/>', array_map(function ($error) {
						return htmlspecialchars($error, ENT_QUOTES, 'UTF-8');
					}, $result['errors']));
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Sends the email with the texts in the form, saved or not, and a sample code that is not a real coupon.
	 */
	public function test(): void {
		$this->load->language('extension/module/birthdaycoupon');

		$json = array();

		list($settings, $error) = $this->form($this->request->post);

		$email = isset($this->request->post['test_email']) ? trim((string)$this->request->post['test_email']) : '';

		if (!$this->user->hasPermission('modify', 'extension/module/birthdaycoupon')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = $this->language->get('error_email');
		} elseif (isset($error['subject']) || isset($error['message'])) {
			$json['error'] = isset($error['subject']) ? reset($error['subject']) : reset($error['message']);
		}

		if (!$json) {
			$library = $this->library($settings);

			$customer = array(
				'firstname'   => $this->user->getUserName(),
				'lastname'    => '',
				'language_id' => isset($this->request->post['test_language_id']) ? (int)$this->request->post['test_language_id'] : (int)$this->config->get('config_language_id')
			);

			$query = $this->db->query("SELECT `firstname`, `lastname` FROM `" . DB_PREFIX . "user` WHERE `user_id` = '" . (int)$this->user->getId() . "'");

			if ($query->num_rows && $query->row['firstname'] !== '') {
				$customer['firstname'] = $query->row['firstname'];
				$customer['lastname'] = $query->row['lastname'];
			}

			try {
				list($subject, $html, $text) = $library->compose($customer, $settings['module_birthdaycoupon_prefix'] . 'SAMPLE12', date('Y-m-d', strtotime('+' . $settings['module_birthdaycoupon_days'] . ' days')));

				$library->mail($email, $subject, $html, $text);

				$json['success'] = sprintf($this->language->get('text_test_sent'), htmlspecialchars($email, ENT_QUOTES, 'UTF-8'));
			} catch (\Throwable $e) {
				$json['error'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Removes a sent-log row, so the customer can get this year's coupon again on the next run.
	 */
	public function delete(): void {
		$this->load->language('extension/module/birthdaycoupon');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/birthdaycoupon')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/module/birthdaycoupon');

			$this->model_extension_module_birthdaycoupon->deleteLog(isset($this->request->post['log_id']) ? (int)$this->request->post['log_id'] : 0);

			$json['success'] = $this->language->get('text_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/module/birthdaycoupon');

		$this->model_extension_module_birthdaycoupon->install();

		$this->load->model('setting/event');

		$events = array(
			'birthdaycoupon_auto'   => array('catalog/controller/common/footer/before', 'auto'),
			'birthdaycoupon_coupon' => array('catalog/model/extension/total/coupon/getCoupon/after', 'coupon')
		);

		foreach ($events as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], 'extension/module/birthdaycoupon/' . $event[1]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/module/birthdaycoupon');

		$this->model_extension_module_birthdaycoupon->uninstall();

		$this->load->model('setting/event');

		foreach (array('birthdaycoupon_auto', 'birthdaycoupon_coupon') as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

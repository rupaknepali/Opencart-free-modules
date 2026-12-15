<?php
namespace Opencart\Admin\Controller\Extension\Birthdaycoupon\Module;
/**
 * Birthday Coupons: settings, upcoming birthdays, the sent log, Run now and a test email.
 */
class Birthdaycoupon extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/birthdaycoupon/module/birthdaycoupon';

	private function defaults(): array {
		return [
			'module_birthdaycoupon_status'         => 0,
			'module_birthdaycoupon_field'          => 0,
			'module_birthdaycoupon_type'           => 'P',
			'module_birthdaycoupon_discount'       => 10,
			'module_birthdaycoupon_total'          => 0,
			'module_birthdaycoupon_shipping'       => 0,
			'module_birthdaycoupon_days'           => 30,
			'module_birthdaycoupon_before'         => 0,
			'module_birthdaycoupon_newsletter'     => 1,
			'module_birthdaycoupon_customer_group' => [],
			'module_birthdaycoupon_prefix'         => 'BDAY-',
			'module_birthdaycoupon_auto'           => 1,
			'module_birthdaycoupon_mail'           => [],
			'module_birthdaycoupon_key'            => ''
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_birthdaycoupon');

		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		if ($data['module_birthdaycoupon_key'] === '') {
			$data['module_birthdaycoupon_key'] = bin2hex(random_bytes(12));
		}

		// Starting texts for every language that has none yet.
		$this->load->language($this->route);

		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if (empty($data['module_birthdaycoupon_mail'][$language['language_id']]['subject'])) {
				$data['module_birthdaycoupon_mail'][$language['language_id']] = [
					'subject' => $this->language->get('default_subject'),
					'message' => $this->language->get('default_message'),
					'button'  => $this->language->get('default_button')
				];
			}
		}

		return $data;
	}

	private function library(array $setting): \Opencart\Extension\Birthdaycoupon\System\Library\Birthdaycoupon {
		return new \Opencart\Extension\Birthdaycoupon\System\Library\Birthdaycoupon($this->registry, $setting, HTTP_CATALOG);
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
		$data['run'] = html_entity_decode($this->url->link($this->route . '.run', $token), ENT_QUOTES, 'UTF-8');
		$data['test'] = html_entity_decode($this->url->link($this->route . '.test', $token), ENT_QUOTES, 'UTF-8');
		$data['delete'] = html_entity_decode($this->url->link($this->route . '.delete', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['custom_field_link'] = $this->url->link('customer/custom_field', $token);

		$setting = $this->setting();

		$data += $setting;

		$data['module_birthdaycoupon_customer_group'] = array_map('intval', (array)$data['module_birthdaycoupon_customer_group']);

		$data['cron'] = HTTP_CATALOG . 'index.php?route=extension/birthdaycoupon/module/birthdaycoupon.run&key=' . $data['module_birthdaycoupon_key'];

		$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

		$model = $this->model_extension_birthdaycoupon_module_birthdaycoupon;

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

		$data['upcoming'] = [];

		foreach (array_slice($library->getUpcoming($today, 30), 0, 50) as $customer) {
			$data['upcoming'][] = [
				'name'     => $customer['firstname'] . ' ' . $customer['lastname'],
				'email'    => $customer['email'],
				'href'     => $this->url->link('customer/customer.form', $token . '&customer_id=' . $customer['customer_id']),
				'birthday' => date($this->language->get('date_format_short'), strtotime($customer['birthday'])),
				'in'       => $customer['in'] == 0 ? $this->language->get('text_today') : sprintf($this->language->get('text_in_days'), $customer['in']),
				'sent'     => $customer['sent']
			];
		}

		$data['logs'] = [];

		foreach ($model->getLogs() as $log) {
			$data['logs'][] = [
				'log_id'  => $log['log_id'],
				'date'    => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'name'    => trim(($log['firstname'] ?? '') . ' ' . ($log['lastname'] ?? '')) ?: $log['email'],
				'href'    => $this->url->link('customer/customer.form', $token . '&customer_id=' . $log['customer_id']),
				'code'    => $log['code'],
				'coupon'  => $log['coupon_id'] ? $this->url->link('marketing/coupon.form', $token . '&coupon_id=' . $log['coupon_id']) : '',
				'success' => (bool)$log['success'],
				'used'    => (int)$log['used'],
				'error'   => $log['error']
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * Reads and checks the form. Returns [settings, errors].
	 */
	private function form(array $post): array {
		$error = [];

		$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

		$field = (int)($post['module_birthdaycoupon_field'] ?? 0);

		if (!in_array($field, array_map('intval', array_column($this->model_extension_birthdaycoupon_module_birthdaycoupon->getDateFields(), 'custom_field_id')))) {
			$error['field'] = $this->language->get('error_field');
		}

		$type = ($post['module_birthdaycoupon_type'] ?? 'P') == 'F' ? 'F' : 'P';
		$discount = (float)($post['module_birthdaycoupon_discount'] ?? 0);

		if ($discount <= 0 || ($type == 'P' && $discount > 100)) {
			$error['discount'] = $this->language->get('error_discount');
		}

		$total = (float)($post['module_birthdaycoupon_total'] ?? 0);

		if ($total < 0) {
			$error['total'] = $this->language->get('error_total');
		}

		$days = (int)($post['module_birthdaycoupon_days'] ?? 0);

		if ($days < 1 || $days > 365) {
			$error['days'] = $this->language->get('error_days');
		}

		$before = (int)($post['module_birthdaycoupon_before'] ?? 0);

		if ($before < 0 || $before > 60) {
			$error['before'] = $this->language->get('error_before');
		}

		$prefix = strtoupper(trim(html_entity_decode((string)($post['module_birthdaycoupon_prefix'] ?? ''), ENT_QUOTES, 'UTF-8')));

		if (!preg_match('/^[A-Z0-9-]{0,12}$/', $prefix)) {
			$error['prefix'] = $this->language->get('error_prefix');
		}

		$mail = [];

		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			$id = $language['language_id'];

			$text = (array)($post['module_birthdaycoupon_mail'][$id] ?? []);

			$mail[$id] = [];

			foreach (['subject', 'message', 'button'] as $key) {
				$mail[$id][$key] = trim(html_entity_decode((string)($text[$key] ?? ''), ENT_QUOTES, 'UTF-8'));
			}

			if ($mail[$id]['subject'] === '' || mb_strlen($mail[$id]['subject']) > 200) {
				$error['subject-' . $id] = $this->language->get('error_subject');
			}

			if (!str_contains($mail[$id]['message'], '{code}')) {
				$error['message-' . $id] = $this->language->get('error_message');
			}
		}

		$key = (string)($post['module_birthdaycoupon_key'] ?? '');

		if (!preg_match('/^[a-f0-9]{24}$/', $key)) {
			$key = bin2hex(random_bytes(12));
		}

		$settings = [
			'module_birthdaycoupon_status'         => (int)!empty($post['module_birthdaycoupon_status']),
			'module_birthdaycoupon_field'          => $field,
			'module_birthdaycoupon_type'           => $type,
			'module_birthdaycoupon_discount'       => $discount,
			'module_birthdaycoupon_total'          => $total,
			'module_birthdaycoupon_shipping'       => (int)!empty($post['module_birthdaycoupon_shipping']),
			'module_birthdaycoupon_days'           => $days,
			'module_birthdaycoupon_before'         => $before,
			'module_birthdaycoupon_newsletter'     => (int)!empty($post['module_birthdaycoupon_newsletter']),
			'module_birthdaycoupon_customer_group' => array_values(array_filter(array_map('intval', (array)($post['module_birthdaycoupon_customer_group'] ?? [])))),
			'module_birthdaycoupon_prefix'         => $prefix,
			'module_birthdaycoupon_auto'           => (int)!empty($post['module_birthdaycoupon_auto']),
			'module_birthdaycoupon_mail'           => $mail,
			'module_birthdaycoupon_key'            => $key
		];

		return [$settings, $error];
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		[$settings, $error] = $this->form($this->request->post);

		if ($error) {
			$json['error'] = $error + ($json['error'] ?? []);

			if (!isset($json['error']['warning'])) {
				$json['error']['warning'] = $this->language->get('error_warning');
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_birthdaycoupon', $settings);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Run now: sends the coupons that are due today with the saved settings.
	 */
	public function run(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$setting = $this->setting();

			if (!$setting['module_birthdaycoupon_status']) {
				$json['error'] = $this->language->get('error_disabled');
			} else {
				$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

				$this->model_extension_birthdaycoupon_module_birthdaycoupon->setLastRun();

				$result = $this->library($setting)->run(date('Y-m-d'));

				$json['success'] = sprintf($this->language->get('text_run'), $result['sent'], $result['failed']);

				if ($result['errors']) {
					$json['success'] .= '<br/>' . implode('<br/>', array_map(fn($error) => htmlspecialchars($error, ENT_QUOTES, 'UTF-8'), $result['errors']));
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
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		[$settings, $error] = $this->form($this->request->post);

		unset($error['field']);

		$email = trim((string)($this->request->post['test_email'] ?? ''));

		if (!filter_var($email, FILTER_VALIDATE_EMAIL)) {
			$error['test-email'] = $this->language->get('error_email');
		}

		if ($error) {
			$json['error'] = $error + ($json['error'] ?? []);
		}

		if (!$json) {
			$library = $this->library($settings);

			$customer = [
				'firstname'   => $this->user->getFirstName() ?: 'Sam',
				'lastname'    => $this->user->getLastName(),
				'language_id' => (int)($this->request->post['test_language_id'] ?? $this->config->get('config_language_id'))
			];

			try {
				[$subject, $html, $text] = $library->compose($customer, ($settings['module_birthdaycoupon_prefix'] ?: '') . 'SAMPLE12', date('Y-m-d', strtotime('+' . $settings['module_birthdaycoupon_days'] . ' days')));

				$library->mail($email, $subject, $html, $text);

				$json['success'] = sprintf($this->language->get('text_test_sent'), htmlspecialchars($email, ENT_QUOTES, 'UTF-8'));
			} catch (\Throwable $e) {
				$json['error']['warning'] = htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Removes a sent-log row, so the customer can get this year's coupon again on the next run.
	 */
	public function delete(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

			$this->model_extension_birthdaycoupon_module_birthdaycoupon->deleteLog((int)($this->request->post['log_id'] ?? 0));

			$json['success'] = $this->language->get('text_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

		$this->model_extension_birthdaycoupon_module_birthdaycoupon->install();

		$this->load->model('setting/event');

		$events = [
			['birthdaycoupon_auto', 'catalog/controller/common/footer/before', 'auto', 'Birthday Coupons: run once an hour on a store visit'],
			['birthdaycoupon_coupon', 'catalog/model/marketing/coupon.getCoupon/after', 'coupon', 'Birthday Coupons: a birthday code only works for its own customer']
		];

		foreach ($events as [$code, $trigger, $method, $description]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent(['code' => $code, 'description' => $description, 'trigger' => $trigger, 'action' => 'extension/birthdaycoupon/module/birthdaycoupon.' . $method, 'status' => 1, 'sort_order' => 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/birthdaycoupon/module/birthdaycoupon');

		$this->model_extension_birthdaycoupon_module_birthdaycoupon->uninstall();

		$this->load->model('setting/event');

		foreach (['birthdaycoupon_auto', 'birthdaycoupon_coupon'] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

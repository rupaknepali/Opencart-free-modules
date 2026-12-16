<?php
/**
 * Telegram & Slack Order Alerts for OpenCart 3: settings, a test button and the send log.
 */
class ControllerExtensionModuleOrderalerts extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_orderalerts_status'           => 0,
			'module_orderalerts_telegram_status'  => 0,
			'module_orderalerts_telegram_token'   => '',
			'module_orderalerts_telegram_chat_id' => '',
			'module_orderalerts_telegram_api'     => 'https://api.telegram.org',
			'module_orderalerts_slack_status'     => 0,
			'module_orderalerts_slack_webhook'    => '',
			'module_orderalerts_notify_new'       => 1,
			'module_orderalerts_notify_status'    => array(),
			'module_orderalerts_products'         => 1,
			'module_orderalerts_contact'          => 0,
			'module_orderalerts_low_stock'        => 0
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_orderalerts');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/orderalerts');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			list($settings, $this->error) = $this->form($this->request->post);

			if (!$this->user->hasPermission('modify', 'extension/module/orderalerts')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			if (!$this->error) {
				$this->load->model('setting/setting');

				$this->model_setting_setting->editSetting('module_orderalerts', $settings);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('extension/module/orderalerts', $token, true));
			}

			if (!isset($this->error['warning'])) {
				$this->error['warning'] = $this->language->get('error_warning');
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/orderalerts', $token, true))
		);

		foreach (array('warning', 'telegram_token', 'telegram_chat_id', 'telegram_api', 'slack_webhook', 'low_stock') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/orderalerts', $token, true);
		$data['test'] = html_entity_decode($this->url->link('extension/module/orderalerts/test', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults()) as $key) {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			}
		}

		$data['module_orderalerts_notify_status'] = array_map('intval', (array)$data['module_orderalerts_notify_status']);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('extension/module/orderalerts');

		$data['logs'] = array();

		foreach ($this->model_extension_module_orderalerts->getLogs() as $log) {
			$data['logs'][] = array(
				'date'     => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'order_id' => $log['order_id'],
				'order'    => $log['order_id'] ? $this->url->link('sale/order/info', $token . '&order_id=' . $log['order_id'], true) : '',
				'channel'  => $this->language->get('text_channel_' . $log['channel']),
				'event'    => $this->language->get('text_event_' . $log['event']),
				'success'  => (bool)$log['success'],
				'response' => $log['response']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/orderalerts', $data));
	}

	/**
	 * Reads and checks the form. Returns [settings, errors].
	 */
	private function form(array $post): array {
		$error = array();

		$value = fn(string $key): string => trim(html_entity_decode(isset($post['module_orderalerts_' . $key]) ? (string)$post['module_orderalerts_' . $key] : '', ENT_QUOTES, 'UTF-8'));

		$telegram_status = (int)!empty($post['module_orderalerts_telegram_status']);
		$slack_status = (int)!empty($post['module_orderalerts_slack_status']);

		$telegram_token = $value('telegram_token');
		$telegram_chat_id = $value('telegram_chat_id');
		$telegram_api = rtrim($value('telegram_api'), '/') ?: 'https://api.telegram.org';
		$slack_webhook = $value('slack_webhook');

		if ($telegram_status) {
			if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $telegram_token)) {
				$error['telegram_token'] = $this->language->get('error_telegram_token');
			}

			if (!preg_match('/^(-?\d+|@[A-Za-z0-9_]{5,})$/', $telegram_chat_id)) {
				$error['telegram_chat_id'] = $this->language->get('error_telegram_chat_id');
			}
		}

		if (!filter_var($telegram_api, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $telegram_api)) {
			$error['telegram_api'] = $this->language->get('error_url');
		}

		if ($slack_status && (!filter_var($slack_webhook, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $slack_webhook))) {
			$error['slack_webhook'] = $this->language->get('error_slack_webhook');
		}

		$low_stock = isset($post['module_orderalerts_low_stock']) ? (int)$post['module_orderalerts_low_stock'] : 0;

		if ($low_stock < 0 || $low_stock > 100000) {
			$error['low_stock'] = $this->language->get('error_low_stock');
		}

		$settings = array(
			'module_orderalerts_status'           => (int)!empty($post['module_orderalerts_status']),
			'module_orderalerts_telegram_status'  => $telegram_status,
			'module_orderalerts_telegram_token'   => $telegram_token,
			'module_orderalerts_telegram_chat_id' => $telegram_chat_id,
			'module_orderalerts_telegram_api'     => $telegram_api,
			'module_orderalerts_slack_status'     => $slack_status,
			'module_orderalerts_slack_webhook'    => $slack_webhook,
			'module_orderalerts_notify_new'       => (int)!empty($post['module_orderalerts_notify_new']),
			'module_orderalerts_notify_status'    => array_values(array_filter(array_map('intval', isset($post['module_orderalerts_notify_status']) ? (array)$post['module_orderalerts_notify_status'] : array()))),
			'module_orderalerts_products'         => (int)!empty($post['module_orderalerts_products']),
			'module_orderalerts_contact'          => (int)!empty($post['module_orderalerts_contact']),
			'module_orderalerts_low_stock'        => $low_stock,
			// The storefront cannot know the admin folder name, so the link target is saved here.
			'module_orderalerts_admin_url'        => HTTP_SERVER
		);

		return array($settings, $error);
	}

	/**
	 * Sends a sample message with the values in the form, saved or not.
	 */
	public function test(): void {
		$this->load->language('extension/module/orderalerts');

		$json = array();

		list($settings, $error) = $this->form($this->request->post);

		if (!$this->user->hasPermission('modify', 'extension/module/orderalerts')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		} elseif ($error) {
			$json['error'] = $error;
		} elseif (!$settings['module_orderalerts_telegram_status'] && !$settings['module_orderalerts_slack_status']) {
			$json['error']['warning'] = $this->language->get('error_no_channel');
		}

		if (!$json) {
			$this->load->model('extension/module/orderalerts');

			$model = $this->model_extension_module_orderalerts;

			$message = array(
				'title'     => sprintf($this->language->get('text_test_title'), html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8')),
				'fields'    => array($this->language->get('text_test_label') => $this->language->get('text_test_value')),
				'items'     => array(),
				'warnings'  => array(),
				'link'      => HTTP_SERVER,
				'link_text' => $this->language->get('text_test_link')
			);

			$results = array();

			if ($settings['module_orderalerts_telegram_status']) {
				$result = $model->sendTelegram($settings['module_orderalerts_telegram_api'], $settings['module_orderalerts_telegram_token'], $settings['module_orderalerts_telegram_chat_id'], $model->toTelegram($message));

				$model->addLog(0, 'telegram', 'test', $result);

				$results[] = sprintf($this->language->get($result['ok'] ? 'text_test_ok' : 'text_test_fail'), $this->language->get('text_channel_telegram'), htmlspecialchars($result['response'], ENT_QUOTES, 'UTF-8'));
			}

			if ($settings['module_orderalerts_slack_status']) {
				$result = $model->sendSlack($settings['module_orderalerts_slack_webhook'], $model->toSlack($message));

				$model->addLog(0, 'slack', 'test', $result);

				$results[] = sprintf($this->language->get($result['ok'] ? 'text_test_ok' : 'text_test_fail'), $this->language->get('text_channel_slack'), htmlspecialchars($result['response'], ENT_QUOTES, 'UTF-8'));
			}

			$json['result'] = implode('<br/>', $results);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('extension/module/orderalerts');

		$this->model_extension_module_orderalerts->install();

		$this->load->model('setting/event');

		$events = array(
			'orderalerts_before' => array('catalog/model/checkout/order/addOrderHistory/before', 'before'),
			'orderalerts_after'  => array('catalog/model/checkout/order/addOrderHistory/after', 'after')
		);

		foreach ($events as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], 'extension/module/orderalerts/' . $event[1]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/module/orderalerts');

		$this->model_extension_module_orderalerts->uninstall();

		$this->load->model('setting/event');

		foreach (array('orderalerts_before', 'orderalerts_after') as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

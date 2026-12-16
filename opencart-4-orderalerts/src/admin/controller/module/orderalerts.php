<?php
namespace Opencart\Admin\Controller\Extension\Orderalerts\Module;
/**
 * Telegram & Slack Order Alerts: settings, a test button and the send log.
 */
class Orderalerts extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/orderalerts/module/orderalerts';

	private function defaults(): array {
		return [
			'module_orderalerts_status'           => 0,
			'module_orderalerts_telegram_status'  => 0,
			'module_orderalerts_telegram_token'   => '',
			'module_orderalerts_telegram_chat_id' => '',
			'module_orderalerts_telegram_api'     => 'https://api.telegram.org',
			'module_orderalerts_slack_status'     => 0,
			'module_orderalerts_slack_webhook'    => '',
			'module_orderalerts_notify_new'       => 1,
			'module_orderalerts_notify_status'    => [],
			'module_orderalerts_products'         => 1,
			'module_orderalerts_contact'          => 0,
			'module_orderalerts_low_stock'        => 0
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_orderalerts');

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
		$data['test'] = html_entity_decode($this->url->link($this->route . '.test', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$data['module_orderalerts_notify_status'] = array_map('intval', (array)$data['module_orderalerts_notify_status']);

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('extension/orderalerts/module/orderalerts');

		$data['logs'] = [];

		foreach ($this->model_extension_orderalerts_module_orderalerts->getLogs() as $log) {
			$data['logs'][] = [
				'date'     => date($this->language->get('datetime_format'), strtotime($log['date_added'])),
				'order_id' => $log['order_id'],
				'order'    => $log['order_id'] ? $this->url->link('sale/order.info', $token . '&order_id=' . $log['order_id']) : '',
				'channel'  => $this->language->get('text_channel_' . $log['channel']),
				'event'    => $this->language->get('text_event_' . $log['event']),
				'success'  => (bool)$log['success'],
				'response' => $log['response']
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

		$value = fn(string $key): string => trim(html_entity_decode((string)($post['module_orderalerts_' . $key] ?? ''), ENT_QUOTES, 'UTF-8'));

		$telegram_status = (int)!empty($post['module_orderalerts_telegram_status']);
		$slack_status = (int)!empty($post['module_orderalerts_slack_status']);

		$telegram_token = $value('telegram_token');
		$telegram_chat_id = $value('telegram_chat_id');
		$telegram_api = rtrim($value('telegram_api'), '/') ?: 'https://api.telegram.org';
		$slack_webhook = $value('slack_webhook');

		if ($telegram_status) {
			if (!preg_match('/^\d+:[A-Za-z0-9_-]{20,}$/', $telegram_token)) {
				$error['telegram-token'] = $this->language->get('error_telegram_token');
			}

			if (!preg_match('/^(-?\d+|@[A-Za-z0-9_]{5,})$/', $telegram_chat_id)) {
				$error['telegram-chat-id'] = $this->language->get('error_telegram_chat_id');
			}
		}

		if (!filter_var($telegram_api, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $telegram_api)) {
			$error['telegram-api'] = $this->language->get('error_url');
		}

		if ($slack_status && (!filter_var($slack_webhook, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $slack_webhook))) {
			$error['slack-webhook'] = $this->language->get('error_slack_webhook');
		}

		$low_stock = (int)($post['module_orderalerts_low_stock'] ?? 0);

		if ($low_stock < 0 || $low_stock > 100000) {
			$error['low-stock'] = $this->language->get('error_low_stock');
		}

		$settings = [
			'module_orderalerts_status'           => (int)!empty($post['module_orderalerts_status']),
			'module_orderalerts_telegram_status'  => $telegram_status,
			'module_orderalerts_telegram_token'   => $telegram_token,
			'module_orderalerts_telegram_chat_id' => $telegram_chat_id,
			'module_orderalerts_telegram_api'     => $telegram_api,
			'module_orderalerts_slack_status'     => $slack_status,
			'module_orderalerts_slack_webhook'    => $slack_webhook,
			'module_orderalerts_notify_new'       => (int)!empty($post['module_orderalerts_notify_new']),
			'module_orderalerts_notify_status'    => array_values(array_filter(array_map('intval', (array)($post['module_orderalerts_notify_status'] ?? [])))),
			'module_orderalerts_products'         => (int)!empty($post['module_orderalerts_products']),
			'module_orderalerts_contact'          => (int)!empty($post['module_orderalerts_contact']),
			'module_orderalerts_low_stock'        => $low_stock,
			// The storefront cannot know the admin folder name, so the link target is saved here.
			'module_orderalerts_admin_url'        => HTTP_SERVER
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
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_orderalerts', $settings);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Sends a sample message with the values in the form, saved or not.
	 */
	public function test(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		[$settings, $error] = $this->form($this->request->post);

		if ($error) {
			$json['error'] = $error + ($json['error'] ?? []);
		} elseif (!$json && !$settings['module_orderalerts_telegram_status'] && !$settings['module_orderalerts_slack_status']) {
			$json['error']['warning'] = $this->language->get('error_no_channel');
		}

		if (!$json) {
			$this->load->model('extension/orderalerts/module/orderalerts');

			$model = $this->model_extension_orderalerts_module_orderalerts;

			$message = [
				'title'     => sprintf($this->language->get('text_test_title'), html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8')),
				'fields'    => [$this->language->get('text_test_label') => $this->language->get('text_test_value')],
				'items'     => [],
				'warnings'  => [],
				'link'      => HTTP_SERVER,
				'link_text' => $this->language->get('text_test_link')
			];

			$results = [];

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
		$this->load->model('extension/orderalerts/module/orderalerts');

		$this->model_extension_orderalerts_module_orderalerts->install();

		$this->load->model('setting/event');

		$events = [
			['orderalerts_before', 'catalog/model/checkout/order.addHistory/before', 'before', 'Telegram & Slack Order Alerts: remember the order status before a change'],
			['orderalerts_after', 'catalog/model/checkout/order.addHistory/after', 'after', 'Telegram & Slack Order Alerts: send new order and status alerts']
		];

		foreach ($events as [$code, $trigger, $method, $description]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent(['code' => $code, 'description' => $description, 'trigger' => $trigger, 'action' => $this->route . '.' . $method, 'status' => 1, 'sort_order' => 0]);
		}
	}

	public function uninstall(): void {
		$this->load->model('extension/orderalerts/module/orderalerts');

		$this->model_extension_orderalerts_module_orderalerts->uninstall();

		$this->load->model('setting/event');

		foreach (['orderalerts_before', 'orderalerts_after'] as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

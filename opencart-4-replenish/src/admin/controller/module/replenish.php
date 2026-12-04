<?php
namespace Opencart\Admin\Controller\Extension\Replenish\Module;
use Opencart\System\Library\Extension\Replenish\Reminder;
/**
 * Replenishment Reminders: settings, reorder intervals per product, preview, send now and log.
 */
class Replenish extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/replenish/module/replenish';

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
		$data['run'] = $this->url->link($this->route . '.run', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['user_token'] = $this->session->data['user_token'];

		$reminder = new Reminder($this->registry);

		foreach (array_keys(Reminder::DEFAULTS) as $key) {
			$data['module_replenish_' . $key] = $reminder->get($key);
		}

		$language_id = (int)$this->config->get('config_language_id');

		// Reorder intervals
		$data['products'] = $this->db->query("SELECT rp.`product_id`, rp.`days`, pd.`name` FROM `" . DB_PREFIX . "replenish_product` rp LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = rp.`product_id` AND pd.`language_id` = '" . $language_id . "') ORDER BY pd.`name`")->rows;

		// Due now (what the next run will send)
		$data['due'] = [];

		foreach ($reminder->due(50) as $row) {
			$data['due'][] = [
				'order_id'   => $row['order_id'],
				'order'      => $this->url->link('sale/order.info', $token . '&order_id=' . (int)$row['order_id']),
				'email'      => $row['email'],
				'name'       => $row['name'],
				'date_added' => date($this->language->get('date_format_short'), strtotime($row['date_added'])),
				'days'       => (int)$row['days']
			];
		}

		$data['mail_off'] = !$this->config->get('config_mail_engine');

		// Log
		$data['log'] = [];

		$query = $this->db->query("SELECT l.*, pd.`name` FROM `" . DB_PREFIX . "replenish_log` l LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.`product_id` = l.`product_id` AND pd.`language_id` = '" . $language_id . "') ORDER BY l.`log_id` DESC LIMIT 20");

		foreach ($query->rows as $row) {
			$data['log'][] = [
				'order_id'   => $row['order_id'],
				'email'      => $row['email'],
				'name'       => $row['name'],
				'status'     => $this->language->get('text_status_' . $row['status']),
				'clicked'    => (bool)$row['clicked'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($row['date_added']))
			];
		}

		$stats = $this->db->query("SELECT COUNT(*) AS sent, SUM(`clicked`) AS clicked FROM `" . DB_PREFIX . "replenish_log` WHERE `status` = 'sent'")->row;

		$data['text_stats'] = sprintf($this->language->get('text_stats'), (int)$stats['sent'], (int)$stats['clicked']);
		$data['optouts'] = (int)$this->db->query("SELECT COUNT(*) AS total FROM `" . DB_PREFIX . "replenish_optout`")->row['total'];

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

		$products = [];

		if (!$json) {
			foreach ((array)($this->request->post['product'] ?? []) as $product_id => $days) {
				$days = (int)$days;

				if ($days < 1 || $days > 365) {
					$json['error']['product-' . (int)$product_id] = $this->language->get('error_days');
				}

				$products[(int)$product_id] = $days;
			}

			foreach (['subject', 'body', 'button'] as $key) {
				if (trim((string)($this->request->post['module_replenish_' . $key] ?? '')) === '') {
					$json['error'][$key] = $this->language->get('error_required');
				}
			}
		}

		if (!$json) {
			$reminder = new Reminder($this->registry);

			$post = [
				'module_replenish_status'  => (int)!empty($this->request->post['module_replenish_status']),
				'module_replenish_consent' => ($this->request->post['module_replenish_consent'] ?? '') == 'all' ? 'all' : 'newsletter',
				'module_replenish_window'  => max(1, min(90, (int)($this->request->post['module_replenish_window'] ?? 14))),
				'module_replenish_limit'   => max(1, min(500, (int)($this->request->post['module_replenish_limit'] ?? 50))),
				'module_replenish_subject' => trim((string)$this->request->post['module_replenish_subject']),
				'module_replenish_body'    => trim((string)$this->request->post['module_replenish_body']),
				'module_replenish_button'  => trim((string)$this->request->post['module_replenish_button'])
			];

			// editSetting() replaces every key of the code: keep the link secret, or sent links stop working.
			$secret = (string)$reminder->get('secret');

			if ($secret !== '') {
				$post['module_replenish_secret'] = $secret;
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_replenish', $post);

			$this->db->query("DELETE FROM `" . DB_PREFIX . "replenish_product`");

			foreach ($products as $product_id => $days) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "replenish_product` SET `product_id` = '" . (int)$product_id . "', `days` = '" . (int)$days . "'");
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * "Send due reminders now" button.
	 */
	public function run(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->config->get('config_mail_engine')) {
			$json['error'] = $this->language->get('error_mail');
		} else {
			$reminder = new Reminder($this->registry);

			if (!$reminder->get('status')) {
				$json['error'] = $this->language->get('error_status');
			} else {
				$result = $reminder->run();

				$json['success'] = sprintf($this->language->get('text_run'), $result['sent'], $result['failed']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		(new Reminder($this->registry))->install();

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('replenish');
		$this->model_setting_cron->addCron('replenish', 'Replenishment Reminders: emails customers whose reorder interval has ended.', 'day', 'extension/replenish/module/replenish.cron', true);
	}

	public function uninstall(): void {
		(new Reminder($this->registry))->uninstall();

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('replenish');
	}
}

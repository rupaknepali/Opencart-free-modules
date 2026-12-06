<?php
namespace Opencart\Catalog\Controller\Extension\Stockalert\Module;
/**
 * Low Stock Alerts: emails the store owner when an order takes a product (or option) down to the
 * threshold, and sends a daily low-stock report from a secret cron URL.
 */
class Stockalert extends \Opencart\System\Engine\Controller {
	/**
	 * Trigger: catalog/model/checkout/order.addHistory/after
	 *
	 * Runs after every order status change, including changes made in the admin. Only the products in
	 * that order are checked, and each item is reported once until it is restocked above the threshold.
	 */
	public function order(string &$route = '', array &$args = [], mixed &$output = null): void {
		if (!isset($args[0]) || !$this->config->get('module_stockalert_status') || !$this->config->get('module_stockalert_instant')) {
			return;
		}

		$order_id = (int)$args[0];

		$product_ids = [];

		$query = $this->db->query("SELECT `product_id`, `master_id` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "'");

		foreach ($query->rows as $row) {
			$product_ids[] = (int)$row['product_id'];

			if ($row['master_id']) {
				$product_ids[] = (int)$row['master_id'];
			}
		}

		if (!$product_ids) {
			return;
		}

		$threshold = (int)$this->config->get('module_stockalert_threshold');

		$this->load->model('extension/stockalert/module/stockalert');

		$this->model_extension_stockalert_module_stockalert->clearRestocked($threshold);

		$low = $this->model_extension_stockalert_module_stockalert->getLowStock($threshold, array_unique($product_ids), (bool)$this->config->get('module_stockalert_options'));

		// Only items that weren't reported yet
		$new = array_diff_key($low, $this->model_extension_stockalert_module_stockalert->getAlerted());

		if ($new && $this->send($new, $order_id)) {
			$this->model_extension_stockalert_module_stockalert->addAlerted($new);
		}
	}

	/**
	 * Daily report: index.php?route=extension/stockalert/module/stockalert.digest&key=SECRET
	 *
	 * Call it once a day from your server's cron. It lists everything at or below the threshold.
	 */
	public function digest(): void {
		$this->response->addHeader('Content-Type: text/plain; charset=utf-8');

		$secret = (string)$this->config->get('module_stockalert_key');
		$key = isset($this->request->get['key']) ? (string)$this->request->get['key'] : '';

		if (!$this->config->get('module_stockalert_status') || $secret === '' || !hash_equals($secret, $key)) {
			http_response_code(403);

			$this->response->setOutput('Forbidden');

			return;
		}

		if (!$this->config->get('module_stockalert_digest')) {
			$this->response->setOutput('The daily report is turned off.');

			return;
		}

		$threshold = (int)$this->config->get('module_stockalert_threshold');

		$this->load->model('extension/stockalert/module/stockalert');

		$this->model_extension_stockalert_module_stockalert->clearRestocked($threshold);

		$low = $this->model_extension_stockalert_module_stockalert->getLowStock($threshold, [], (bool)$this->config->get('module_stockalert_options'));

		if (!$low) {
			$this->response->setOutput('No low-stock products. Nothing sent.');
		} elseif ($this->send($low)) {
			// Items in the report don't need a separate order alert as well.
			$this->model_extension_stockalert_module_stockalert->addAlerted($low);

			$this->response->setOutput('Sent the low-stock report: ' . count($low) . ' item(s).');
		} else {
			$this->response->setOutput('Store email is not set up (System > Settings > Mail). Nothing sent.');
		}
	}

	private function send(array $items, int $order_id = 0): bool {
		if (!$this->config->get('config_mail_engine')) {
			return false;
		}

		// A prefix keeps these texts from replacing the language of the page that changed the order.
		$this->load->language('extension/stockalert/module/stockalert', 'stockalert');

		$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$threshold = (int)$this->config->get('module_stockalert_threshold');

		if ($order_id) {
			$subject = sprintf($this->language->get('stockalert_text_subject_order'), count($items), $order_id, $store_name);
			$intro = sprintf($this->language->get('stockalert_text_intro_order'), $order_id, $threshold);
		} else {
			$subject = sprintf($this->language->get('stockalert_text_subject_digest'), count($items), $store_name);
			$intro = sprintf($this->language->get('stockalert_text_intro_digest'), $threshold);
		}

		$data['title'] = $subject;
		$data['intro'] = $intro;
		$data['column_product'] = $this->language->get('stockalert_column_product');
		$data['column_model'] = $this->language->get('stockalert_column_model');
		$data['column_quantity'] = $this->language->get('stockalert_column_quantity');
		$data['text_footer'] = $this->language->get('stockalert_text_footer');

		$data['items'] = array_values($items);

		$emails = array_filter(array_map('trim', explode(',', (string)$this->config->get('module_stockalert_email'))));

		if (!$emails) {
			$emails = [(string)$this->config->get('config_email')];
		}

		$mail_option = [
			'parameter'     => $this->config->get('config_mail_parameter'),
			'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
			'smtp_username' => $this->config->get('config_mail_smtp_username'),
			'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
			'smtp_port'     => $this->config->get('config_mail_smtp_port'),
			'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
		];

		$html = $this->load->view('extension/stockalert/mail/stockalert', $data);

		try {
			foreach ($emails as $email) {
				$mail = new \Opencart\System\Library\Mail($this->config->get('config_mail_engine'), $mail_option);
				$mail->setTo($email);
				$mail->setFrom($this->config->get('config_email'));
				$mail->setSender($store_name);
				$mail->setSubject($subject);
				$mail->setHtml($html);
				$mail->send();
			}
		} catch (\Exception $e) {
			// A mail problem must never break the order status change.
			$this->log->write('Low Stock Alerts: ' . $e->getMessage());

			return false;
		}

		return true;
	}
}

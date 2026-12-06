<?php
/**
 * Low Stock Alerts for OpenCart 3.0.x: emails the store owner when an order takes a product (or option) down to
 * the threshold, and sends a daily low-stock report from a secret cron URL.
 */
class ControllerExtensionModuleStockalert extends Controller {
	/**
	 * Trigger: catalog/model/checkout/order/addOrderHistory/after
	 *
	 * Runs after every order status change, including changes made in the admin (through the API). Only the
	 * products in that order are checked, and each item is reported once until it is restocked above the threshold.
	 */
	public function order(&$route = '', &$args = array(), &$output = null) {
		if (!isset($args[0]) || !$this->config->get('module_stockalert_status') || !$this->config->get('module_stockalert_instant')) {
			return;
		}

		$order_id = (int)$args[0];

		$product_ids = array();

		$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "order_product` WHERE `order_id` = '" . $order_id . "'");

		foreach ($query->rows as $row) {
			$product_ids[] = (int)$row['product_id'];
		}

		if (!$product_ids) {
			return;
		}

		$threshold = (int)$this->config->get('module_stockalert_threshold');

		$this->load->model('extension/module/stockalert');

		$this->model_extension_module_stockalert->clearRestocked($threshold);

		$low = $this->model_extension_module_stockalert->getLowStock($threshold, array_unique($product_ids), (bool)$this->config->get('module_stockalert_options'));

		// Only items that weren't reported yet
		$new = array_diff_key($low, $this->model_extension_module_stockalert->getAlerted());

		if ($new && $this->send($new, $order_id)) {
			$this->model_extension_module_stockalert->addAlerted($new);
		}
	}

	/**
	 * Daily report: index.php?route=extension/module/stockalert/digest&key=SECRET
	 *
	 * Call it once a day from your server's cron. It lists everything at or below the threshold.
	 */
	public function digest() {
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

		$this->load->model('extension/module/stockalert');

		$this->model_extension_module_stockalert->clearRestocked($threshold);

		$low = $this->model_extension_module_stockalert->getLowStock($threshold, array(), (bool)$this->config->get('module_stockalert_options'));

		if (!$low) {
			$this->response->setOutput('No low-stock products. Nothing sent.');
		} elseif ($this->send($low)) {
			// Items in the report don't need a separate order alert as well.
			$this->model_extension_module_stockalert->addAlerted($low);

			$this->response->setOutput('Sent the low-stock report: ' . count($low) . ' item(s).');
		} else {
			$this->response->setOutput('Store email is not set up (System > Settings > Mail). Nothing sent.');
		}
	}

	private function send($items, $order_id = 0) {
		if (!$this->config->get('config_mail_engine')) {
			return false;
		}

		// A separate language object keeps these texts from replacing the language of the current page.
		$this->load->language('extension/module/stockalert', 'stockalert');

		$language = $this->language->get('stockalert');

		$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		$threshold = (int)$this->config->get('module_stockalert_threshold');

		if ($order_id) {
			$subject = sprintf($language->get('text_subject_order'), count($items), $order_id, $store_name);
			$intro = sprintf($language->get('text_intro_order'), $order_id, $threshold);
		} else {
			$subject = sprintf($language->get('text_subject_digest'), count($items), $store_name);
			$intro = sprintf($language->get('text_intro_digest'), $threshold);
		}

		$data['title'] = $subject;
		$data['intro'] = $intro;
		$data['column_product'] = $language->get('column_product');
		$data['column_model'] = $language->get('column_model');
		$data['column_quantity'] = $language->get('column_quantity');
		$data['text_footer'] = $language->get('text_footer');

		$data['items'] = array_values($items);

		$emails = array_filter(array_map('trim', explode(',', (string)$this->config->get('module_stockalert_email'))));

		if (!$emails) {
			$emails = array((string)$this->config->get('config_email'));
		}

		$html = $this->load->view('extension/module/stockalert_mail', $data);

		try {
			foreach ($emails as $email) {
				$mail = new Mail($this->config->get('config_mail_engine'));
				$mail->parameter = $this->config->get('config_mail_parameter');
				$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
				$mail->smtp_username = $this->config->get('config_mail_smtp_username');
				$mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
				$mail->smtp_port = $this->config->get('config_mail_smtp_port');
				$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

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

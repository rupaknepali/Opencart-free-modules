<?php
namespace Opencart\Catalog\Controller\Extension\Unpaidcancel\Module;
/**
 * Auto-Cancel Unpaid Orders: send a payment reminder, then cancel orders that are still unpaid.
 *
 * The status change goes through OpenCart's own addHistory(), so stock is returned, the customer gets the
 * usual order update email (when "notify" is on) and other extensions see the change.
 */
class Unpaidcancel extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/unpaidcancel/module/unpaidcancel';

	private function setting(): array {
		$keys = ['status', 'methods', 'statuses', 'remind', 'cancel', 'cancel_status', 'notify', 'remind_text', 'cancel_text'];

		$setting = [];

		foreach ($keys as $key) {
			$setting['module_unpaidcancel_' . $key] = $this->config->get('module_unpaidcancel_' . $key);
		}

		return $setting;
	}

	/**
	 * Remind and cancel what is due. Returns ['reminded' => [order ids], 'cancelled' => [...], 'errors' => [...]].
	 */
	private function process(): array {
		$this->load->language($this->route);
		$this->load->model('extension/unpaidcancel/module/unpaidcancel');
		$this->load->model('checkout/order');

		$setting = $this->setting();

		$result = ['reminded' => [], 'cancelled' => [], 'errors' => []];

		$cancel_days = (int)$setting['module_unpaidcancel_cancel'];
		$cancel_status_id = (int)$setting['module_unpaidcancel_cancel_status'];
		$notify = (bool)$setting['module_unpaidcancel_notify'];

		foreach ($this->model_extension_unpaidcancel_module_unpaidcancel->getDue($setting) as $order) {
			$text = trim(html_entity_decode((string)$setting['module_unpaidcancel_' . ($order['action'] == 'cancel' ? 'cancel' : 'remind') . '_text'], ENT_QUOTES, 'UTF-8'));

			if ($text === '') {
				$text = $this->language->get($order['action'] == 'cancel' ? 'text_cancel_default' : 'text_remind_default');
			}

			$comment = str_replace(
				['{order_id}', '{total}', '{days}', '{days_left}', '{firstname}'],
				[$order['order_id'], $this->currency->format((float)$order['total'], $order['currency_code'], (float)$order['currency_value']), $cancel_days, max(1, $cancel_days - (int)floor($order['hours'] / 24)), $order['firstname']],
				$text
			);

			try {
				if ($order['action'] == 'cancel') {
					$this->model_checkout_order->addHistory((int)$order['order_id'], $cancel_status_id, $comment, $notify);
					$this->model_extension_unpaidcancel_module_unpaidcancel->addLog((int)$order['order_id'], 'cancel', $cancel_status_id);

					$result['cancelled'][] = (int)$order['order_id'];
				} else {
					// Same status again: only adds the comment to the history and emails it to the customer.
					$this->model_checkout_order->addHistory((int)$order['order_id'], (int)$order['order_status_id'], $comment, true);
					$this->model_extension_unpaidcancel_module_unpaidcancel->addLog((int)$order['order_id'], 'reminder', (int)$order['order_status_id']);

					$result['reminded'][] = (int)$order['order_id'];
				}
			} catch (\Throwable $e) {
				// For example a mail server error: note it and go on with the next order.
				$result['errors'][] = 'Order ' . (int)$order['order_id'] . ': ' . $e->getMessage();
			}
		}

		return $result;
	}

	/**
	 * The cron URL: index.php?route=extension/unpaidcancel/module/unpaidcancel.run&key=...
	 */
	public function run(): void {
		$key = (string)$this->config->get('module_unpaidcancel_key');

		if (!$this->config->get('module_unpaidcancel_status') || $key === '' || !hash_equals($key, (string)($this->request->get['key'] ?? ''))) {
			$json = ['error' => 'Not allowed.'];
		} else {
			$this->load->model('extension/unpaidcancel/module/unpaidcancel');

			$this->model_extension_unpaidcancel_module_unpaidcancel->setLastRun(time());

			$json = $this->process();
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * catalog/controller/common/footer/before: without a cron job, run at most once an hour on a store visit.
	 */
	public function auto(string &$route, array &$args): void {
		if (!$this->config->get('module_unpaidcancel_status') || !$this->config->get('module_unpaidcancel_auto') || (int)$this->config->get('module_unpaidcancel_last') > time() - 3600) {
			return;
		}

		$this->config->set('module_unpaidcancel_last', time());

		$this->load->model('extension/unpaidcancel/module/unpaidcancel');

		$this->model_extension_unpaidcancel_module_unpaidcancel->setLastRun(time());

		$this->process();
	}
}

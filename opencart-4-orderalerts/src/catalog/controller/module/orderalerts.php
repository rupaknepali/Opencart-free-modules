<?php
namespace Opencart\Catalog\Controller\Extension\Orderalerts\Module;
/**
 * Telegram & Slack Order Alerts: posts new orders and chosen status changes to a Telegram chat
 * and a Slack channel.
 *
 * Admin status changes in OpenCart 4 go through the storefront API, so these two events see them too.
 */
class Orderalerts extends \Opencart\System\Engine\Controller {
	private static array $previous = [];

	/**
	 * Event: catalog/model/checkout/order.addHistory/before. Remembers the status before the change.
	 */
	public function before(string &$route, array &$args): void {
		if (!$this->config->get('module_orderalerts_status')) {
			return;
		}

		$order_id = (int)($args[0] ?? 0);

		$this->load->model('extension/orderalerts/module/orderalerts');

		self::$previous[$order_id] = $this->model_extension_orderalerts_module_orderalerts->getOrderStatusId($order_id);
	}

	/**
	 * Event: catalog/model/checkout/order.addHistory/after. Status 0 to anything else is a new order.
	 */
	public function after(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($args[0] ?? 0);

		if (!$this->config->get('module_orderalerts_status') || !array_key_exists($order_id, self::$previous)) {
			return;
		}

		$previous = self::$previous[$order_id];

		unset(self::$previous[$order_id]);

		$this->load->model('extension/orderalerts/module/orderalerts');

		// Read the saved status: an anti-fraud extension can change the one that was passed in.
		$current = $this->model_extension_orderalerts_module_orderalerts->getOrderStatusId($order_id);

		if ($current == $previous || !$current) {
			return;
		}

		if (!$previous) {
			if ($this->config->get('module_orderalerts_notify_new')) {
				$this->notify($order_id, 'new', $current, '');
			}
		} elseif (in_array($current, array_map('intval', (array)$this->config->get('module_orderalerts_notify_status')))) {
			$this->notify($order_id, 'status', $current, (string)($args[2] ?? ''));
		}
	}

	private function notify(int $order_id, string $event, int $order_status_id, string $comment): void {
		$this->load->model('checkout/order');

		$order_info = $this->model_checkout_order->getOrder($order_id);

		if (!$order_info) {
			return;
		}

		$this->load->language('extension/orderalerts/module/orderalerts');

		$model = $this->model_extension_orderalerts_module_orderalerts;

		$decode = fn($text): string => html_entity_decode((string)$text, ENT_QUOTES, 'UTF-8');
		$money = fn($amount): string => $this->currency->format((float)$amount, $order_info['currency_code'], (float)$order_info['currency_value']);

		$store = $decode($order_info['store_name']);
		$status = $decode($model->getOrderStatusName($order_status_id, (int)$order_info['language_id']));

		if ($event == 'new') {
			$title = sprintf($this->language->get('text_new_order'), $order_id, $store);
		} else {
			$title = sprintf($this->language->get('text_status_order'), $order_id, $status);
		}

		$customer = trim($decode($order_info['firstname'] . ' ' . $order_info['lastname']));

		$place = array_filter([
			$decode(($order_info['shipping_city'] ?? '') ?: ($order_info['payment_city'] ?? '')),
			($order_info['shipping_iso_code_2'] ?? '') ?: ($order_info['payment_iso_code_2'] ?? '')
		]);

		if ($place) {
			$customer .= ' (' . implode(', ', $place) . ')';
		}

		$fields = [
			$this->language->get('text_total')    => $money($order_info['total']),
			$this->language->get('text_customer') => $customer
		];

		if ($this->config->get('module_orderalerts_contact')) {
			$fields[$this->language->get('text_email')] = $decode($order_info['email']);

			if ($order_info['telephone']) {
				$fields[$this->language->get('text_telephone')] = $decode($order_info['telephone']);
			}
		}

		if ($event == 'new') {
			$fields[$this->language->get('text_status')] = $status;

			if (!empty($order_info['payment_method']['name'])) {
				$fields[$this->language->get('text_payment')] = $decode($order_info['payment_method']['name']);
			}

			if (!empty($order_info['shipping_method']['name'])) {
				$fields[$this->language->get('text_shipping')] = $decode($order_info['shipping_method']['name']);
			}
		}

		$comment = trim($decode($comment));

		if ($comment !== '') {
			$fields[$this->language->get('text_comment')] = mb_substr($comment, 0, 300);
		}

		$items = [];
		$warnings = [];

		if ($event == 'new') {
			if ($this->config->get('module_orderalerts_products')) {
				$products = $this->model_checkout_order->getProducts($order_id);

				foreach (array_slice($products, 0, 20) as $product) {
					$total = (float)$product['total'] + ($this->config->get('config_tax') ? (float)$product['tax'] * (int)$product['quantity'] : 0);

					$items[] = sprintf($this->language->get('text_item'), (int)$product['quantity'], $decode($product['name']), $money($total));
				}

				if (count($products) > 20) {
					$items[] = sprintf($this->language->get('text_more'), count($products) - 20);
				}
			}

			$threshold = (int)$this->config->get('module_orderalerts_low_stock');

			if ($threshold > 0) {
				foreach ($model->getLowStock($order_id, $threshold) as $product) {
					$warnings[] = sprintf($this->language->get('text_low_stock'), $decode($product['name']), (int)$product['quantity']);
				}
			}
		}

		$link = '';

		$admin = (string)$this->config->get('module_orderalerts_admin_url');

		if ($admin !== '') {
			// No user_token in the link: whoever opens it still has to log in.
			$link = rtrim($admin, '/') . '/index.php?route=sale/order.info&order_id=' . $order_id;
		}

		$model->send($order_id, $event, [
			'title'     => $title,
			'fields'    => $fields,
			'items'     => $items,
			'warnings'  => $warnings,
			'link'      => $link,
			'link_text' => $this->language->get('text_open')
		]);
	}
}

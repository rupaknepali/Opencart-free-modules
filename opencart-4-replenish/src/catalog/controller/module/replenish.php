<?php
namespace Opencart\Catalog\Controller\Extension\Replenish\Module;
use Opencart\System\Library\Extension\Replenish\Reminder;
/**
 * Replenishment Reminders: daily cron job, one-click reorder link and unsubscribe page.
 */
class Replenish extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/replenish/module/replenish';

	/**
	 * OpenCart cron (Extensions > Cron Jobs, cycle "day").
	 */
	public function cron(int $cron_id = 0, string $code = '', string $cycle = '', string $date_added = '', string $date_modified = ''): void {
		// Only OpenCart's cron runner may call this, never a browser visiting the route.
		if (str_starts_with((string)($this->request->get['route'] ?? ''), 'extension/replenish')) {
			return;
		}

		(new Reminder($this->registry))->run();
	}

	/**
	 * The order line from a signed link, or [] when the link is not valid.
	 */
	private function line(Reminder $reminder): array {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		$product_id = (int)($this->request->get['product_id'] ?? 0);
		$email = html_entity_decode((string)($this->request->get['email'] ?? ''), ENT_QUOTES, 'UTF-8');
		$token = (string)($this->request->get['token'] ?? '');

		if (!$order_id || !$product_id || $email === '' || !hash_equals($reminder->token($order_id, $product_id, $email), $token)) {
			return [];
		}

		$query = $this->db->query("SELECT op.`order_product_id`, op.`product_id`, op.`quantity`, o.`email` FROM `" . DB_PREFIX . "order_product` op JOIN `" . DB_PREFIX . "order` o ON (o.`order_id` = op.`order_id`) WHERE op.`order_id` = '" . $order_id . "' AND op.`product_id` = '" . $product_id . "' AND LOWER(o.`email`) = '" . $this->db->escape(strtolower($email)) . "' LIMIT 1");

		return $query->row ? ['order_id' => $order_id] + $query->row : [];
	}

	/**
	 * GET: puts the same product, quantity and options in the cart and opens the cart.
	 * Falls back to the product page when the product or its options changed.
	 */
	public function reorder(): void {
		$reminder = new Reminder($this->registry);

		$line = $this->line($reminder);

		$language = 'language=' . $this->config->get('config_language');

		if (!$line) {
			$this->response->redirect($this->url->link('common/home', $language));

			return;
		}

		// OpenCart's session cookie is SameSite=Strict, so a click from an email (Gmail, Outlook, any other
		// site) arrives without it and would fill a new, empty session. Answer the first request with a page
		// that reloads the link from this site, so the browser sends the shopper's own cookie the second time.
		// The new session cookie this first request created is dropped, so it can't replace the real one.
		if (empty($this->request->get['go'])) {
			header_remove('Set-Cookie');

			$next = htmlspecialchars($reminder->link('reorder', $line) . '&go=1', ENT_QUOTES, 'UTF-8');

			$this->response->addHeader('Cache-Control: no-store');
			$this->response->addHeader('X-Robots-Tag: noindex');
			$this->response->setOutput('<!DOCTYPE html><html><head><meta charset="utf-8"><meta name="viewport" content="width=device-width, initial-scale=1"><meta http-equiv="refresh" content="0;url=' . $next . '"><title>…</title></head><body><p style="font-family:sans-serif;margin:2rem"><a href="' . $next . '">Continue to your cart</a></p></body></html>');

			return;
		}

		$this->db->query("UPDATE `" . DB_PREFIX . "replenish_log` SET `clicked` = '1' WHERE `order_id` = '" . (int)$line['order_id'] . "' AND `product_id` = '" . (int)$line['product_id'] . "'");

		$this->load->model('catalog/product');

		$product_url = $this->url->link('product/product', $language . '&product_id=' . (int)$line['product_id'], true);

		$product = $this->model_catalog_product->getProduct((int)$line['product_id']);

		if (!$product) {
			$this->response->redirect($this->url->link('common/home', $language));

			return;
		}

		// Map the ordered options back to the product's current option IDs.
		$current = [];

		foreach ($this->model_catalog_product->getOptions((int)$line['product_id']) as $option) {
			$values = [];

			foreach ($option['product_option_value'] as $value) {
				$values[] = (int)$value['product_option_value_id'];
			}

			$current[(int)$option['product_option_id']] = ['type' => $option['type'], 'required' => (bool)$option['required'], 'values' => $values];
		}

		$options = [];

		$ordered = $this->db->query("SELECT oo.`product_option_id`, oo.`product_option_value_id`, oo.`value`, oo.`type` FROM `" . DB_PREFIX . "order_option` oo WHERE oo.`order_id` = '" . (int)$line['order_id'] . "' AND oo.`order_product_id` = '" . (int)$line['order_product_id'] . "'");

		foreach ($ordered->rows as $row) {
			$id = (int)$row['product_option_id'];

			if (!isset($current[$id])) {
				$this->response->redirect($product_url);

				return;
			}

			if (in_array($row['type'], ['select', 'radio', 'checkbox'])) {
				if (!in_array((int)$row['product_option_value_id'], $current[$id]['values'])) {
					$this->response->redirect($product_url);

					return;
				}

				if ($row['type'] == 'checkbox') {
					$options[$id][] = (int)$row['product_option_value_id'];
				} else {
					$options[$id] = (int)$row['product_option_value_id'];
				}
			} elseif ($row['type'] != 'file') {
				$options[$id] = $row['value'];
			}
		}

		foreach ($current as $id => $option) {
			if ($option['required'] && empty($options[$id])) {
				$this->response->redirect($product_url);

				return;
			}
		}

		$quantity = max((int)$line['quantity'], (int)$product['minimum'], 1);

		$this->cart->add((int)$line['product_id'], $quantity, $options, 0);

		// Shipping and payment methods depend on the cart, as core does after cart changes.
		unset($this->session->data['shipping_method'], $this->session->data['shipping_methods'], $this->session->data['payment_method'], $this->session->data['payment_methods']);

		$this->response->redirect($this->url->link('checkout/cart', $language, true));
	}

	/**
	 * GET shows a confirm button; POST records the opt-out. A GET alone never unsubscribes,
	 * because email security scanners open every link in a message.
	 */
	public function unsubscribe(): void {
		$this->load->language($this->route);

		$reminder = new Reminder($this->registry);

		$line = $this->line($reminder);

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))]
		];

		if (!$line) {
			$data['message'] = $this->language->get('error_link');
			$data['form'] = false;
		} elseif ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "replenish_optout` SET `email` = '" . $this->db->escape(strtolower($line['email'])) . "', `date_added` = NOW()");

			$data['message'] = $this->language->get('text_done');
			$data['form'] = false;
		} else {
			$data['message'] = sprintf($this->language->get('text_confirm'), htmlspecialchars($line['email'], ENT_QUOTES, 'UTF-8'));
			$data['form'] = true;
			$data['action'] = $reminder->link('unsubscribe', ['order_id' => $line['order_id'], 'product_id' => $line['product_id'], 'email' => $line['email']]);
		}

		$data['continue'] = $this->url->link('common/home', 'language=' . $this->config->get('config_language'));

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->addHeader('X-Robots-Tag: noindex');
		$this->response->setOutput($this->load->view($this->route, $data));
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\Discountonnextpurchase\Module;
/**
 * DiscountOnNextPurchase: admin settings, discount conditions, order status triggers,
 * multilingual email templates, and sent/used coupon tracker.
 */
class Discountonnextpurchase extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/discountonnextpurchase/module/discountonnextpurchase';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_discountonnextpurchase_module_discountonnextpurchase;
	}

	private function defaults(int $language_id): array {
		$complete = (array)$this->config->get('config_complete_status');

		return [
			'module_discountonnextpurchase_status'          => 0,
			'module_discountonnextpurchase_order_statuses'  => array_map('intval', $complete ?: [5]),
			'module_discountonnextpurchase_min_order_total' => 50,
			'module_discountonnextpurchase_customer_groups' => [],
			'module_discountonnextpurchase_frequency'       => 'every_order',
			'module_discountonnextpurchase_discount_type'   => 'P',
			'module_discountonnextpurchase_discount'        => 10,
			'module_discountonnextpurchase_min_cart_total'  => 0,
			'module_discountonnextpurchase_valid_days'      => 14,
			'module_discountonnextpurchase_logged_only'     => 1,
			'module_discountonnextpurchase_free_shipping'   => 0,
			'module_discountonnextpurchase_prefix'          => 'NEXT',
			'module_discountonnextpurchase_products'        => [],
			'module_discountonnextpurchase_categories'      => [],
			'module_discountonnextpurchase_text'            => [
				$language_id => [
					'email_subject' => 'Thanks for order #{order_id}! Here is {discount} off your next order',
					'email_body'    => "Hi {firstname} {lastname},\n\nThank you for your order #{order_id} ({order_total}) at {store}!\n\nUse code {code} on your next purchase to get {discount} off (valid until {expires}).\n\nMinimum cart total: {min_cart_total}\n\nWe look forward to seeing you again!"
				]
			]
		];
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_discountonnextpurchase', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_discountonnextpurchase', 0);
		}

		$data = [];
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();

		$this->load->model('localisation/language');
		$this->load->model('localisation/order_status');
		$this->load->model('customer/customer_group');
		$this->load->model('setting/store');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['store_id'] = $store_id;
		$data['stores'] = [['store_id' => 0, 'name' => $this->language->get('text_default_store')]];
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token), ENT_QUOTES, 'UTF-8');
		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['product_autocomplete'] = html_entity_decode($this->url->link('catalog/product.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['category_autocomplete'] = html_entity_decode($this->url->link('catalog/category.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$default_lang_id = (int)$this->config->get('config_language_id');
		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_discountonnextpurchase_text']) ?: [
			'email_subject' => 'Thanks for order #{order_id}! Here is {discount} off your next order',
			'email_body'    => "Hi {firstname},\n\nUse coupon {code} for {discount} off before {expires}."
		];
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_discountonnextpurchase_text'][$lid])) {
				$data['module_discountonnextpurchase_text'][$lid] = $fallback;
			}
		}

		$data['selected_products'] = [];
		foreach ((array)$data['module_discountonnextpurchase_products'] as $pid) {
			$info = $this->model_catalog_product->getProduct((int)$pid);
			if ($info) {
				$data['selected_products'][] = ['product_id' => (int)$info['product_id'], 'name' => $info['name']];
			}
		}

		$data['selected_categories'] = [];
		foreach ((array)$data['module_discountonnextpurchase_categories'] as $cid) {
			$info = $this->model_catalog_category->getCategory((int)$cid);
			if ($info) {
				$data['selected_categories'][] = [
					'category_id' => (int)$info['category_id'],
					'name'        => ($info['path'] ? $info['path'] . ' > ' : '') . $info['name']
				];
			}
		}

		$data['currency'] = $this->config->get('config_currency');
		$tracking = $this->model()->getTrackingStats($store_id);
		$data['summary'] = $tracking['summary'];
		$data['logs'] = [];
		foreach ($tracking['rows'] as $row) {
			$data['logs'][] = [
				'order_id'      => (int)$row['order_id'],
				'order_href'    => $this->url->link('sale/order.info', $token . '&order_id=' . (int)$row['order_id']),
				'customer_name' => $row['customer_name'],
				'email'         => $row['email'],
				'order_total'   => $this->currency->format((float)$row['order_total'], $data['currency']),
				'code'          => $row['code'],
				'discount_text' => $row['discount_text'],
				'used_count'    => (int)$row['used_count'],
				'used_orders'   => $row['used_orders'],
				'date_added'    => $row['date_added'],
				'date_end'      => $row['date_end']
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$discount_type = ($post['module_discountonnextpurchase_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$discount = max(0.01, (float)($post['module_discountonnextpurchase_discount'] ?? 10));
			if ($discount_type === 'P' && $discount > 100) {
				$json['error'] = $this->language->get('error_percent');
			}
		}

		if (!$json) {
			$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_discountonnextpurchase_prefix'] ?? 'NEXT')));
			if ($prefix === '') {
				$prefix = 'NEXT';
			}

			$texts = [];
			foreach ((array)($post['module_discountonnextpurchase_text'] ?? []) as $lid => $row) {
				$texts[(int)$lid] = [
					'email_subject' => trim(html_entity_decode((string)($row['email_subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'email_body'    => trim(html_entity_decode((string)($row['email_body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				];
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_discountonnextpurchase', [
				'module_discountonnextpurchase_status'          => (int)!empty($post['module_discountonnextpurchase_status']),
				'module_discountonnextpurchase_order_statuses'  => array_values(array_unique(array_map('intval', (array)($post['module_discountonnextpurchase_order_statuses'] ?? [])))),
				'module_discountonnextpurchase_min_order_total' => max(0, (float)($post['module_discountonnextpurchase_min_order_total'] ?? 0)),
				'module_discountonnextpurchase_customer_groups' => array_values(array_unique(array_map('intval', (array)($post['module_discountonnextpurchase_customer_groups'] ?? [])))),
				'module_discountonnextpurchase_frequency'       => ($post['module_discountonnextpurchase_frequency'] ?? 'every_order') === 'once_per_customer' ? 'once_per_customer' : 'every_order',
				'module_discountonnextpurchase_discount_type'   => $discount_type,
				'module_discountonnextpurchase_discount'        => $discount,
				'module_discountonnextpurchase_min_cart_total'  => max(0, (float)($post['module_discountonnextpurchase_min_cart_total'] ?? 0)),
				'module_discountonnextpurchase_valid_days'      => max(1, min(365, (int)($post['module_discountonnextpurchase_valid_days'] ?? 14))),
				'module_discountonnextpurchase_logged_only'     => (int)!empty($post['module_discountonnextpurchase_logged_only']),
				'module_discountonnextpurchase_free_shipping'   => (int)!empty($post['module_discountonnextpurchase_free_shipping']),
				'module_discountonnextpurchase_prefix'          => substr($prefix, 0, 10),
				'module_discountonnextpurchase_products'        => array_values(array_unique(array_map('intval', (array)($post['module_discountonnextpurchase_products'] ?? [])))),
				'module_discountonnextpurchase_categories'      => array_values(array_unique(array_map('intval', (array)($post['module_discountonnextpurchase_categories'] ?? [])))),
				'module_discountonnextpurchase_text'            => $texts
			], $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('discountonnextpurchase_history');

		$this->model_setting_event->addEvent([
			'code'        => 'discountonnextpurchase_history',
			'description' => 'DiscountOnNextPurchase: issue next-order coupon when order hits configured status',
			'trigger'     => 'catalog/model/checkout/order.addHistory/after',
			'action'      => 'extension/discountonnextpurchase/module/discountonnextpurchase.onOrderHistory',
			'status'      => 1,
			'sort_order'  => 10
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('discountonnextpurchase_history');
	}
}

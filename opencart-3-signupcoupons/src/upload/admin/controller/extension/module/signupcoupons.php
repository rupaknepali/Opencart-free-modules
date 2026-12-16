<?php
/**
 * SignUpCoupons for OpenCart 3.0.5.1: admin settings, product/category pickers, and logs.
 */
class ControllerExtensionModuleSignupcoupons extends Controller {
	private $error = array();
	private $route = 'extension/module/signupcoupons';

	private function defaults(int $language_id): array {
		return array(
			'module_signupcoupons_status'        => 0,
			'module_signupcoupons_discount_type' => 'P',
			'module_signupcoupons_discount'      => 10,
			'module_signupcoupons_min_total'     => 0,
			'module_signupcoupons_valid_days'    => 3,
			'module_signupcoupons_prefix'        => 'WELCOME',
			'module_signupcoupons_auto_apply'    => 1,
			'module_signupcoupons_products'      => array(),
			'module_signupcoupons_categories'    => array(),
			'module_signupcoupons_bar_status'    => 1,
			'module_signupcoupons_bar_hide_auth' => 1,
			'module_signupcoupons_bar_bg'        => '#111827',
			'module_signupcoupons_bar_color'     => '#ffffff',
			'module_signupcoupons_bar_border'    => '#f6821f',
			'module_signupcoupons_text'          => array(
				$language_id => array(
					'bar_text'      => 'New here? Register today and get {discount} off your first order (valid for {days} days)!',
					'bar_btn'       => 'Sign Up Now',
					'email_subject' => 'Welcome to {store}! Here is your {discount} coupon: {code}',
					'email_body'    => "Hi {firstname},\n\nThanks for creating an account at {store}!\n\nUse coupon code {code} at checkout to save {discount} (minimum order: {min_total}).\n\nHurry - your welcome coupon expires on {expires}."
				)
			)
		);
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_signupcoupons', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_signupcoupons', 0);
		}

		$data = array();
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);
		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');

		$this->model_extension_module_signupcoupons->ensureTables();

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$discount_type = ($post['module_signupcoupons_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$discount = max(0.01, (float)($post['module_signupcoupons_discount'] ?? 10));
			$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_signupcoupons_prefix'] ?? 'WELCOME')));
			if ($prefix === '') {
				$prefix = 'WELCOME';
			}

			$texts = array();
			foreach ((array)($post['module_signupcoupons_text'] ?? array()) as $lid => $row) {
				$lid = (int)$lid;
				$texts[$lid] = array(
					'bar_text'      => trim(html_entity_decode((string)($row['bar_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'bar_btn'       => trim(html_entity_decode((string)($row['bar_btn'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'email_subject' => trim(html_entity_decode((string)($row['email_subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'email_body'    => trim(html_entity_decode((string)($row['email_body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				);
			}

			$hex = function (string $v, string $fb): string {
				return preg_match('/^#[0-9a-fA-F]{6}$/', $v) ? $v : $fb;
			};

			$this->model_setting_setting->editSetting('module_signupcoupons', array(
				'module_signupcoupons_status'        => (int)!empty($post['module_signupcoupons_status']),
				'module_signupcoupons_discount_type' => $discount_type,
				'module_signupcoupons_discount'      => $discount,
				'module_signupcoupons_min_total'     => max(0, (float)($post['module_signupcoupons_min_total'] ?? 0)),
				'module_signupcoupons_valid_days'    => max(1, min(365, (int)($post['module_signupcoupons_valid_days'] ?? 3))),
				'module_signupcoupons_prefix'        => substr($prefix, 0, 10),
				'module_signupcoupons_auto_apply'    => (int)!empty($post['module_signupcoupons_auto_apply']),
				'module_signupcoupons_products'      => array_values(array_unique(array_map('intval', (array)($post['module_signupcoupons_products'] ?? array())))),
				'module_signupcoupons_categories'    => array_values(array_unique(array_map('intval', (array)($post['module_signupcoupons_categories'] ?? array())))),
				'module_signupcoupons_bar_status'    => (int)!empty($post['module_signupcoupons_bar_status']),
				'module_signupcoupons_bar_hide_auth' => (int)!empty($post['module_signupcoupons_bar_hide_auth']),
				'module_signupcoupons_bar_bg'        => $hex((string)($post['module_signupcoupons_bar_bg'] ?? ''), '#111827'),
				'module_signupcoupons_bar_color'     => $hex((string)($post['module_signupcoupons_bar_color'] ?? ''), '#ffffff'),
				'module_signupcoupons_bar_border'    => $hex((string)($post['module_signupcoupons_bar_border'] ?? ''), '#f6821f'),
				'module_signupcoupons_text'          => $texts
			), $store_id);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link($this->route, $token . '&store_id=' . $store_id, true));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id, true))
		);

		$data['store_id'] = $store_id;
		$data['stores'] = array(array('store_id' => 0, 'name' => $this->language->get('text_default_store')));
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = array('store_id' => (int)$store['store_id'], 'name' => $store['name']);
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token, true), ENT_QUOTES, 'UTF-8');
		$data['action'] = $this->url->link($this->route, $token . '&store_id=' . $store_id, true);
		$data['product_autocomplete'] = html_entity_decode($this->url->link('catalog/product/autocomplete', $token, true), ENT_QUOTES, 'UTF-8');
		$data['category_autocomplete'] = html_entity_decode($this->url->link('catalog/category/autocomplete', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$languages = $this->model_localisation_language->getLanguages();
		$data['languages'] = array_values($languages);
		$default_lang_id = (int)$this->config->get('config_language_id');

		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_signupcoupons_text']) ?: array(
			'bar_text'      => 'Register today and get {discount} off!',
			'bar_btn'       => 'Sign Up Now',
			'email_subject' => 'Your welcome coupon: {code}',
			'email_body'    => "Hi {firstname},\n\nUse code {code} for {discount} off before {expires}."
		);
		foreach ($data['languages'] as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_signupcoupons_text'][$lid])) {
				$data['module_signupcoupons_text'][$lid] = $fallback;
			}
		}

		$data['selected_products'] = array();
		foreach ((array)$data['module_signupcoupons_products'] as $pid) {
			$info = $this->model_catalog_product->getProduct((int)$pid);
			if ($info) {
				$data['selected_products'][] = array('product_id' => (int)$info['product_id'], 'name' => $info['name']);
			}
		}

		$data['selected_categories'] = array();
		foreach ((array)$data['module_signupcoupons_categories'] as $cid) {
			$info = $this->model_catalog_category->getCategory((int)$cid);
			if ($info) {
				$data['selected_categories'][] = array(
					'category_id' => (int)$info['category_id'],
					'name'        => ($info['path'] ? $info['path'] . ' > ' : '') . $info['name']
				);
			}
		}

		$data['currency'] = $this->config->get('config_currency');
		$data['logs'] = array();
		foreach ($this->model_extension_module_signupcoupons->getLogs($store_id) as $row) {
			$data['logs'][] = array(
				'customer_name' => trim((string)$row['customer_name']) ?: ('#' . (int)$row['customer_id']),
				'customer_href' => $this->url->link('customer/customer/edit', $token . '&customer_id=' . (int)$row['customer_id'], true),
				'email'         => $row['email'],
				'code'          => $row['code'],
				'used'          => (int)$row['used_count'],
				'date_added'    => $row['date_added'],
				'date_end'      => $row['date_end']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		} elseif (($this->request->post['module_signupcoupons_discount_type'] ?? 'P') === 'P' && (float)($this->request->post['module_signupcoupons_discount'] ?? 0) > 100) {
			$this->error['warning'] = $this->language->get('error_percent');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model($this->route);
		$this->model_extension_module_signupcoupons->ensureTables();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('signupcoupons_register');
		$this->model_setting_event->deleteEventByCode('signupcoupons_bar');

		$this->model_setting_event->addEvent('signupcoupons_register', 'catalog/model/account/customer/addCustomer/after', 'extension/module/signupcoupons/onRegister');
		$this->model_setting_event->addEvent('signupcoupons_bar', 'catalog/view/common/header/after', 'extension/module/signupcoupons/bannerBar');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('signupcoupons_register');
		$this->model_setting_event->deleteEventByCode('signupcoupons_bar');
	}
}

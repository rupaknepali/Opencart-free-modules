<?php
/**
 * OrderSuccessPage for OpenCart 3.0.5.1: admin settings for visibility toggles, date formats,
 * next-order coupon offer, promoted/related products, multistore, and Custom CSS.
 */
class ControllerExtensionModuleOrdersuccesspage extends Controller {
	private $error = array();
	private $route = 'extension/module/ordersuccesspage';

	private function defaults(int $language_id): array {
		return array(
			'module_ordersuccesspage_status'           => 0,
			'module_ordersuccesspage_show_order_info'  => 1,
			'module_ordersuccesspage_show_addresses'   => 1,
			'module_ordersuccesspage_show_products'    => 1,
			'module_ordersuccesspage_show_images'      => 1,
			'module_ordersuccesspage_show_comment'     => 1,
			'module_ordersuccesspage_date_format'      => 'F j, Y',
			'module_ordersuccesspage_coupon_status'    => 1,
			'module_ordersuccesspage_coupon_type'      => 'P',
			'module_ordersuccesspage_coupon_discount'  => 10,
			'module_ordersuccesspage_coupon_min_total' => 0,
			'module_ordersuccesspage_coupon_days'      => 14,
			'module_ordersuccesspage_show_related'     => 1,
			'module_ordersuccesspage_promoted'         => array(),
			'module_ordersuccesspage_promoted_limit'   => 4,
			'module_ordersuccesspage_custom_css'       => '',
			'module_ordersuccesspage_text'             => array(
				$language_id => array(
					'heading'     => 'Thank you, {firstname}! Order #{order_id} is confirmed.',
					'intro'       => 'We have received your order of {total} and are preparing it for dispatch.',
					'coupon_text' => 'Enjoy {discount} off your next purchase using code {code} (valid until {expires}).',
					'promo_title' => 'You May Also Like',
					'footer_note' => ''
				)
			)
		);
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_ordersuccesspage', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_ordersuccesspage', 0);
		}

		$data = array();
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('catalog/product');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$allowed_formats = array('F j, Y', 'M j, Y', 'Y-m-d', 'd/m/Y', 'm/d/Y', 'F j, Y H:i');
			$date_format = in_array($post['module_ordersuccesspage_date_format'] ?? '', $allowed_formats, true)
				? $post['module_ordersuccesspage_date_format']
				: 'F j, Y';

			$coupon_type = ($post['module_ordersuccesspage_coupon_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$coupon_discount = max(0.01, (float)($post['module_ordersuccesspage_coupon_discount'] ?? 10));

			$texts = array();
			foreach ((array)($post['module_ordersuccesspage_text'] ?? array()) as $lid => $row) {
				$lid = (int)$lid;
				$texts[$lid] = array(
					'heading'     => trim(html_entity_decode((string)($row['heading'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'intro'       => trim(html_entity_decode((string)($row['intro'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'coupon_text' => trim(html_entity_decode((string)($row['coupon_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'promo_title' => trim(html_entity_decode((string)($row['promo_title'] ?? 'You May Also Like'), ENT_QUOTES, 'UTF-8')),
					'footer_note' => trim(html_entity_decode((string)($row['footer_note'] ?? ''), ENT_QUOTES, 'UTF-8'))
				);
			}

			$this->model_setting_setting->editSetting('module_ordersuccesspage', array(
				'module_ordersuccesspage_status'           => (int)!empty($post['module_ordersuccesspage_status']),
				'module_ordersuccesspage_show_order_info'  => (int)!empty($post['module_ordersuccesspage_show_order_info']),
				'module_ordersuccesspage_show_addresses'   => (int)!empty($post['module_ordersuccesspage_show_addresses']),
				'module_ordersuccesspage_show_products'    => (int)!empty($post['module_ordersuccesspage_show_products']),
				'module_ordersuccesspage_show_images'      => (int)!empty($post['module_ordersuccesspage_show_images']),
				'module_ordersuccesspage_show_comment'     => (int)!empty($post['module_ordersuccesspage_show_comment']),
				'module_ordersuccesspage_date_format'      => $date_format,
				'module_ordersuccesspage_coupon_status'    => (int)!empty($post['module_ordersuccesspage_coupon_status']),
				'module_ordersuccesspage_coupon_type'      => $coupon_type,
				'module_ordersuccesspage_coupon_discount'  => $coupon_discount,
				'module_ordersuccesspage_coupon_min_total' => max(0, (float)($post['module_ordersuccesspage_coupon_min_total'] ?? 0)),
				'module_ordersuccesspage_coupon_days'      => max(1, min(365, (int)($post['module_ordersuccesspage_coupon_days'] ?? 14))),
				'module_ordersuccesspage_show_related'     => (int)!empty($post['module_ordersuccesspage_show_related']),
				'module_ordersuccesspage_promoted'         => array_values(array_unique(array_map('intval', (array)($post['module_ordersuccesspage_promoted'] ?? array())))),
				'module_ordersuccesspage_promoted_limit'   => max(1, min(12, (int)($post['module_ordersuccesspage_promoted_limit'] ?? 4))),
				'module_ordersuccesspage_custom_css'       => trim(html_entity_decode((string)($post['module_ordersuccesspage_custom_css'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'module_ordersuccesspage_text'             => $texts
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
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$languages = $this->model_localisation_language->getLanguages();
		$data['languages'] = array_values($languages);
		$default_lang_id = (int)$this->config->get('config_language_id');

		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_ordersuccesspage_text']) ?: array(
			'heading'     => 'Thank you, {firstname}! Order #{order_id} is confirmed.',
			'intro'       => 'We have received your order of {total}.',
			'coupon_text' => 'Save {discount} on your next order with {code}.',
			'promo_title' => 'You May Also Like',
			'footer_note' => ''
		);
		foreach ($data['languages'] as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_ordersuccesspage_text'][$lid])) {
				$data['module_ordersuccesspage_text'][$lid] = $fallback;
			}
		}

		$data['date_formats'] = array(
			'F j, Y'     => date('F j, Y') . ' (F j, Y)',
			'M j, Y'     => date('M j, Y') . ' (M j, Y)',
			'Y-m-d'      => date('Y-m-d') . ' (Y-m-d)',
			'd/m/Y'      => date('d/m/Y') . ' (d/m/Y)',
			'm/d/Y'      => date('m/d/Y') . ' (m/d/Y)',
			'F j, Y H:i' => date('F j, Y H:i') . ' (F j, Y H:i)'
		);

		$data['promoted_products'] = array();
		foreach ((array)$data['module_ordersuccesspage_promoted'] as $pid) {
			$info = $this->model_catalog_product->getProduct((int)$pid);
			if ($info) {
				$data['promoted_products'][] = array('product_id' => (int)$info['product_id'], 'name' => $info['name']);
			}
		}

		$data['currency'] = $this->config->get('config_currency');
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		} elseif (($this->request->post['module_ordersuccesspage_coupon_type'] ?? 'P') === 'P' && (float)($this->request->post['module_ordersuccesspage_coupon_discount'] ?? 0) > 100) {
			$this->error['warning'] = $this->language->get('error_percent');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('ordersuccesspage_capture');
		$this->model_setting_event->deleteEventByCode('ordersuccesspage_history');
		$this->model_setting_event->deleteEventByCode('ordersuccesspage_render');

		$this->model_setting_event->addEvent('ordersuccesspage_capture', 'catalog/controller/checkout/success/before', 'extension/module/ordersuccesspage/captureOrder');
		$this->model_setting_event->addEvent('ordersuccesspage_history', 'catalog/model/checkout/order/addOrderHistory/after', 'extension/module/ordersuccesspage/captureHistory');
		$this->model_setting_event->addEvent('ordersuccesspage_render', 'catalog/view/common/success/after', 'extension/module/ordersuccesspage/render');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('ordersuccesspage_capture');
		$this->model_setting_event->deleteEventByCode('ordersuccesspage_history');
		$this->model_setting_event->deleteEventByCode('ordersuccesspage_render');
	}
}

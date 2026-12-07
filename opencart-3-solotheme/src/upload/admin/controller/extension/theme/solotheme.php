<?php
/**
 * Solo One-Product Theme for OpenCart 3: settings per store (the promoted product, buy-now flow, landing page
 * content and design). The storefront part is catalog/controller/extension/theme/solotheme.php, run by events.
 */
class ControllerExtensionThemeSolotheme extends Controller {
	private $route = 'extension/theme/solotheme';

	private $events = [
		'solotheme_header'  => ['catalog/view/common/header/after', 'header'],
		'solotheme_meta'    => ['catalog/controller/common/header/before', 'homeMeta'],
		'solotheme_home'    => ['catalog/view/common/home/before', 'home'],
		'solotheme_added'   => ['catalog/controller/checkout/cart/add/after', 'added'],
		'solotheme_cart'    => ['catalog/controller/checkout/cart/before', 'cartPage'],
		'solotheme_button'  => ['catalog/view/product/*/before', 'buttonText'],
		'solotheme_button2' => ['catalog/view/extension/module/*/before', 'buttonText']
	];

	public static function defaults(): array {
		return [
			'status'           => 1,
			'directory'        => 'solotheme',
			'product_id'       => 0,
			'buy_now'          => 1,
			'single_item'      => 0,
			'skip_cart'        => 0,
			'button_text'      => 'Buy now',
			'effect'           => 'book',
			'scheme'           => 'dark',
			'color_primary'    => '#7c5cff',
			'color_accent'     => '#ff8a3d',
			'color_background' => '#0b0b14',
			'color_text'       => '#f4f4fb',
			'font'             => 'Outfit',
			'font_source'      => 'google',
			'minimal_header'   => 1,
			'eyebrow'          => 'New release',
			'headline'         => '',
			'subheadline'      => '',
			'guarantee'        => '30-day money-back guarantee',
			'features'         => "fa-bolt | Fast to start | Open it today and see results by the weekend.\nfa-leaf | Made with care | Responsibly sourced, printed and packed.\nfa-truck | Ships in 24 hours | Tracked delivery to your door.\nfa-shield | Risk free | Not for you? Send it back within 30 days.",
			'offer_end'        => '',
			'show_marquee'     => 1,
			'show_gallery'     => 1,
			'show_description' => 1,
			'details_style'    => 'auto',
			'sample_pages'     => '',
			'show_specs'       => 1,
			'show_reviews'     => 1,
			'sticky_bar'       => 1,
			'particles'        => 1,
			// OpenCart 3 reads these from the active theme on category, product, cart and other pages.
			'product_limit'              => 15,
			'product_description_length' => 100,
			'image_category_width'   => 80,  'image_category_height'   => 80,
			'image_thumb_width'      => 228, 'image_thumb_height'      => 228,
			'image_popup_width'      => 500, 'image_popup_height'      => 500,
			'image_product_width'    => 228, 'image_product_height'    => 228,
			'image_additional_width' => 74,  'image_additional_height' => 74,
			'image_related_width'    => 200, 'image_related_height'    => 200,
			'image_compare_width'    => 90,  'image_compare_height'    => 90,
			'image_wishlist_width'   => 47,  'image_wishlist_height'   => 47,
			'image_cart_width'       => 47,  'image_cart_height'       => 47,
			'image_location_width'   => 268, 'image_location_height'   => 50
		];
	}

	public static function fonts(): array {
		return ['Outfit' => 'Outfit', 'Inter' => 'Inter', 'Poppins' => 'Poppins', 'Space Grotesk' => 'Space Grotesk', 'DM Sans' => 'DM Sans', 'Playfair Display' => 'Playfair Display (serif)', 'Fraunces' => 'Fraunces (serif)', 'system' => 'System UI (no download)'];
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$store_id = (int)($this->request->get['store_id'] ?? 0);
		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=theme', true)],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id, true)]
		];

		$data['save'] = html_entity_decode($this->url->link($this->route . '/save', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=theme', true);
		$data['settings'] = $store_id ? $this->url->link('setting/store/edit', $token . '&store_id=' . $store_id, true) : $this->url->link('setting/setting', $token, true);
		$data['user_token'] = $this->session->data['user_token'];

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('theme_solotheme', $store_id);

		$data['s'] = [];

		foreach (self::defaults() as $key => $value) {
			$data['s'][$key] = array_key_exists('theme_solotheme_' . $key, $saved) ? $saved['theme_solotheme_' . $key] : $value;
		}

		$data['product_name'] = '';

		if ($data['s']['product_id']) {
			$this->load->model('catalog/product');

			$product_info = $this->model_catalog_product->getProduct((int)$data['s']['product_id']);

			if ($product_info) {
				$data['product_name'] = $product_info['name'];
			}
		}

		$data['fonts'] = self::fonts();
		$data['store_id'] = $store_id;
		$data['image_keys'] = ['category', 'thumb', 'popup', 'product', 'additional', 'related', 'compare', 'wishlist', 'cart', 'location'];

		// Is Solo the store's theme yet?
		$data['active'] = $this->model_setting_setting->getSettingValue('config_theme', $store_id) == 'solotheme';

		$this->load->model('setting/store');

		$data['stores'] = [['store_id' => 0, 'name' => $this->config->get('config_name')]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		foreach ($data['stores'] as &$store) {
			$store['href'] = $this->url->link($this->route, $token . '&store_id=' . $store['store_id'], true);
		}

		unset($store);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, array_merge($this->language->all(), $data)));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		$store_id = (int)($this->request->get['store_id'] ?? 0);

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;
		$settings = [];

		foreach (self::defaults() as $key => $default) {
			// Request data arrives HTML-encoded: store plain text, escape on output.
			$value = html_entity_decode(trim((string)($post[$key] ?? $default)), ENT_QUOTES, 'UTF-8');

			if ($key == 'directory') {
				$value = 'solotheme';
			} elseif (strpos($key, 'color_') === 0) {
				if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
					$json['error'][$key] = $this->language->get('error_color');
				}

				$value = strtolower($value);
			} elseif (in_array($key, ['status', 'buy_now', 'single_item', 'skip_cart', 'minimal_header', 'show_marquee', 'show_gallery', 'show_description', 'show_specs', 'show_reviews', 'sticky_bar', 'particles'])) {
				$value = (int)!empty($value);
			} elseif ($key == 'product_id') {
				$value = (int)$value;
			} elseif (strpos($key, 'image_') === 0 || in_array($key, ['product_limit', 'product_description_length'])) {
				if ((int)$value < 1) {
					$json['error'][$key] = $this->language->get('error_number');
				}

				$value = (int)$value;
			} elseif ($key == 'features') {
				$value = utf8_substr(strip_tags($value), 0, 2000);
			} elseif ($key == 'sample_pages') {
				$value = utf8_substr(strip_tags($value), 0, 20000);
			} elseif ($key == 'offer_end') {
				if ($value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
					$json['error']['offer_end'] = $this->language->get('error_date');
				}
			} else {
				$value = utf8_substr(strip_tags($value), 0, 255);
			}

			$settings['theme_solotheme_' . $key] = $value;
		}

		$allowed = ['effect' => ['book', 'tilt', 'spin'], 'scheme' => ['dark', 'light'], 'font_source' => ['google', 'system'], 'details_style' => ['auto', 'flip', 'text']];

		foreach ($allowed as $key => $values) {
			if (!in_array($settings['theme_solotheme_' . $key], $values, true)) {
				$settings['theme_solotheme_' . $key] = self::defaults()[$key];
			}
		}

		if (!isset(self::fonts()[$settings['theme_solotheme_font']])) {
			$settings['theme_solotheme_font'] = 'Outfit';
		}

		$this->load->model('setting/setting');

		// OpenCart 3 shows "A theme has not been assigned to this store!" when the store's theme is switched off.
		if (!$settings['theme_solotheme_status'] && $this->model_setting_setting->getSettingValue('config_theme', $store_id) == 'solotheme') {
			$json['error']['warning'] = $this->language->get('error_status');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('theme_solotheme', $settings, $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		foreach ($this->events as $code => $event) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $event[0], 'extension/theme/solotheme/' . $event[1]);
		}

		// OpenCart 3 stops the storefront with "A theme has not been assigned" unless the theme has its settings,
		// so store 0 gets the defaults right away. Other stores get them on their first save.
		$this->load->model('setting/setting');

		$settings = [];

		foreach (self::defaults() as $key => $value) {
			$settings['theme_solotheme_' . $key] = $value;
		}

		$this->model_setting_setting->editSetting('theme_solotheme', $settings, 0);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach (array_keys($this->events) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}

		$this->load->model('setting/setting');
		$this->load->model('setting/store');

		$this->model_setting_setting->deleteSetting('theme_solotheme', 0);

		foreach ($this->model_setting_store->getStores() as $store) {
			$this->model_setting_setting->deleteSetting('theme_solotheme', (int)$store['store_id']);
		}
	}
}

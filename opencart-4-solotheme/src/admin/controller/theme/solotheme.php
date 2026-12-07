<?php
namespace Opencart\Admin\Controller\Extension\Solotheme\Theme;
/**
 * Solo One-Product Theme: settings per store (the promoted product, buy-now flow, landing page content and design).
 */
class Solotheme extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/solotheme/theme/solotheme';

	public static function defaults(): array {
		return [
			'status'           => 0,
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
			'features'         => "fa-bolt | Fast to start | Open it today and see results by the weekend.\nfa-leaf | Made with care | Responsibly sourced, printed and packed.\nfa-truck-fast | Ships in 24 hours | Tracked delivery to your door.\nfa-shield-heart | Risk free | Not for you? Send it back within 30 days.",
			'offer_end'        => '',
			'show_marquee'     => 1,
			'show_gallery'     => 1,
			'show_description' => 1,
			'details_style'    => 'auto',
			'sample_pages'     => '',
			'show_specs'       => 1,
			'show_reviews'     => 1,
			'sticky_bar'       => 1,
			'particles'        => 1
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
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=theme')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=theme');
		$data['settings'] = $this->url->link('setting/setting', $token);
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

		// Is Solo the store's theme yet? (Settings > Edit store > Option > Theme)
		$data['active'] = $this->model_setting_setting->getValue('config_theme', $store_id) == 'solotheme';

		$this->load->model('setting/store');

		$data['stores'] = [['store_id' => 0, 'name' => $this->config->get('config_name')]];

		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		foreach ($data['stores'] as &$store) {
			$store['href'] = $this->url->link($this->route, $token . '&store_id=' . $store['store_id']);
		}

		unset($store);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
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

			if (str_starts_with($key, 'color_')) {
				if (!preg_match('/^#[0-9a-fA-F]{6}$/', $value)) {
					$json['error'][$key] = $this->language->get('error_color');
				}

				$value = strtolower($value);
			} elseif (in_array($key, ['status', 'buy_now', 'single_item', 'skip_cart', 'minimal_header', 'show_marquee', 'show_gallery', 'show_description', 'show_specs', 'show_reviews', 'sticky_bar', 'particles'])) {
				$value = (int)!empty($value);
			} elseif ($key == 'product_id') {
				$value = (int)$value;
			} elseif ($key == 'features') {
				$value = oc_substr(strip_tags($value), 0, 2000);
			} elseif ($key == 'sample_pages') {
				$value = oc_substr(strip_tags($value), 0, 20000);
			} elseif ($key == 'offer_end') {
				if ($value !== '' && !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $value)) {
					$json['error']['offer_end'] = $this->language->get('error_date');
				}
			} else {
				$value = oc_substr(strip_tags($value), 0, 255);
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

		if ($settings['theme_solotheme_status'] && !$settings['theme_solotheme_product_id']) {
			$json['error']['product'] = $this->language->get('error_product');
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
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('solotheme');

		$this->model_setting_startup->addStartup([
			'code'        => 'solotheme',
			'description' => 'Solo One-Product Theme: landing homepage and buy-now checkout',
			'action'      => 'catalog/extension/solotheme/startup/solotheme',
			'status'      => 1,
			'sort_order'  => 2
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('solotheme');

		$this->load->model('setting/setting');

		$this->load->model('setting/store');

		$this->model_setting_setting->deleteSetting('theme_solotheme', 0);

		foreach ($this->model_setting_store->getStores() as $store) {
			$this->model_setting_setting->deleteSetting('theme_solotheme', (int)$store['store_id']);
		}
	}
}

<?php
/**
 * AmazonAffiliate for OpenCart 3.0.5.1: Amazon Creators API (OAuth 2.0) search/ASIN
 * importer, OpenCart catalog product creation, price sync cron, and click analytics.
 */
class ControllerExtensionModuleAmazonaffiliate extends Controller {
	private $error = array();
	private $route = 'extension/module/amazonaffiliate';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_amazonaffiliate;
	}

	private function defaults(int $language_id): array {
		return array(
			'module_amazonaffiliate_status'        => 0,
			'module_amazonaffiliate_region'        => 'na',
			'module_amazonaffiliate_marketplace'   => 'www.amazon.com',
			'module_amazonaffiliate_client_id'     => '',
			'module_amazonaffiliate_client_secret' => '',
			'module_amazonaffiliate_partner_tag'   => '',
			'module_amazonaffiliate_markup'        => 0,
			'module_amazonaffiliate_replace_cart'  => 1,
			'module_amazonaffiliate_category_id'   => 0,
			'module_amazonaffiliate_cron_key'      => '',
			'module_amazonaffiliate_text'          => array(
				$language_id => array(
					'button_label' => 'Buy on Amazon',
					'disclosure'   => 'As an Amazon Associate I earn from qualifying purchases.'
				)
			)
		);
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_amazonaffiliate', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_amazonaffiliate', 0);
		}

		$data = array();
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		if ($data['module_amazonaffiliate_cron_key'] === '') {
			$data['module_amazonaffiliate_cron_key'] = bin2hex(random_bytes(16));
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();

		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('catalog/category');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$region = (string)($post['module_amazonaffiliate_region'] ?? 'na');
			if (!in_array($region, array('na', 'eu', 'fe'), true)) {
				$region = 'na';
			}

			$cron_key = preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_amazonaffiliate_cron_key'] ?? ''));
			if ($cron_key === '') {
				$cron_key = bin2hex(random_bytes(16));
			}

			$texts = array();
			foreach ((array)($post['module_amazonaffiliate_text'] ?? array()) as $lid => $row) {
				$texts[(int)$lid] = array(
					'button_label' => trim(html_entity_decode((string)($row['button_label'] ?? 'Buy on Amazon'), ENT_QUOTES, 'UTF-8')),
					'disclosure'   => trim(html_entity_decode((string)($row['disclosure'] ?? ''), ENT_QUOTES, 'UTF-8'))
				);
			}

			$this->model_setting_setting->editSetting('module_amazonaffiliate', array(
				'module_amazonaffiliate_status'        => (int)!empty($post['module_amazonaffiliate_status']),
				'module_amazonaffiliate_region'        => $region,
				'module_amazonaffiliate_marketplace'   => trim((string)($post['module_amazonaffiliate_marketplace'] ?? 'www.amazon.com')),
				'module_amazonaffiliate_client_id'     => trim((string)($post['module_amazonaffiliate_client_id'] ?? '')),
				'module_amazonaffiliate_client_secret' => trim((string)($post['module_amazonaffiliate_client_secret'] ?? '')),
				'module_amazonaffiliate_partner_tag'   => trim((string)($post['module_amazonaffiliate_partner_tag'] ?? '')),
				'module_amazonaffiliate_markup'        => (float)($post['module_amazonaffiliate_markup'] ?? 0),
				'module_amazonaffiliate_replace_cart'  => (int)!empty($post['module_amazonaffiliate_replace_cart']),
				'module_amazonaffiliate_category_id'   => max(0, (int)($post['module_amazonaffiliate_category_id'] ?? 0)),
				'module_amazonaffiliate_cron_key'      => $cron_key,
				'module_amazonaffiliate_text'          => $texts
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
		$store_url = defined('HTTP_CATALOG') ? HTTP_CATALOG : '';
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = array('store_id' => (int)$store['store_id'], 'name' => $store['name']);
			if ((int)$store['store_id'] === $store_id && !empty($store['url'])) {
				$store_url = $store['url'];
			}
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token, true), ENT_QUOTES, 'UTF-8');
		$data['action'] = $this->url->link($this->route, $token . '&store_id=' . $store_id, true);
		$data['search_url'] = html_entity_decode($this->url->link($this->route . '/search', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['import_url'] = html_entity_decode($this->url->link($this->route . '/importProduct', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['sync_url'] = html_entity_decode($this->url->link($this->route . '/syncAll', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;
		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name'));

		$default_lang_id = (int)$this->config->get('config_language_id');
		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_amazonaffiliate_text']) ?: array(
			'button_label' => 'Buy on Amazon',
			'disclosure'   => 'As an Amazon Associate I earn from qualifying purchases.'
		);
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_amazonaffiliate_text'][$lid])) {
				$data['module_amazonaffiliate_text'][$lid] = $fallback;
			}
		}

		$data['cron_url'] = rtrim((string)$store_url, '/') . '/index.php?route=extension/module/amazonaffiliate/cron&key=' . $data['module_amazonaffiliate_cron_key'] . '&store_id=' . $store_id;
		$data['marketplaces'] = array('www.amazon.com', 'www.amazon.co.uk', 'www.amazon.ca', 'www.amazon.de', 'www.amazon.fr', 'www.amazon.co.jp', 'www.amazon.in', 'www.amazon.com.au');

		$imported = $this->model()->getImportedProducts($store_id);
		$total_clicks = 0;
		foreach ($imported as &$row) {
			$row['edit_href'] = $this->url->link('catalog/product/edit', $token . '&product_id=' . (int)$row['product_id'], true);
			$row['price_formatted'] = $this->currency->format((float)$row['last_price'], (string)$this->config->get('config_currency'));
			$total_clicks += (int)$row['clicks'];
		}
		unset($row);

		$data['imported'] = $imported;
		$data['summary'] = array(
			'products' => count($imported),
			'clicks'   => $total_clicks
		);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function search(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$query = trim(html_entity_decode((string)($post['query'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$search_type = ($post['search_type'] ?? 'keywords') === 'asin' ? 'asin' : 'keywords';
			$use_demo = !empty($post['demo']);

			$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));

			if ($use_demo) {
				$json['items'] = $this->model()->sampleCreatorsItems($query, $settings);
				$json['notice'] = $this->language->get('text_demo_loaded');
			} elseif ($query === '') {
				$json['error'] = $this->language->get('error_query');
			} else {
				$res = $this->model()->queryCreatorsApi($settings, $search_type, $query);
				if (!empty($res['error'])) {
					$json['error'] = $res['error'];
				} else {
					$json['items'] = $res['items'];
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function importProduct(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));

			$asin = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($post['asin'] ?? '')));
			$title = trim(html_entity_decode((string)($post['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($asin === '' || $title === '') {
				$json['error'] = $this->language->get('error_item');
			} else {
				$category_id = (int)($post['category_id'] ?? $settings['module_amazonaffiliate_category_id']);
				$price = max(0, (float)($post['price'] ?? 0));
				$markup = (float)$settings['module_amazonaffiliate_markup'];
				if ($markup != 0) {
					$price = round($price * (1 + ($markup / 100)), 2);
				}

				$url = html_entity_decode((string)($post['url'] ?? ''), ENT_QUOTES, 'UTF-8');
				$tag = trim((string)$settings['module_amazonaffiliate_partner_tag']);
				if ($url === '') {
					$url = 'https://' . $settings['module_amazonaffiliate_marketplace'] . '/dp/' . $asin . ($tag !== '' ? '?tag=' . rawurlencode($tag) : '');
				} elseif ($tag !== '' && stripos($url, 'tag=') === false) {
					$url .= (strpos($url, '?') === false ? '?' : '&') . 'tag=' . rawurlencode($tag);
				}

				$product_id = $this->model()->upsertOpenCartProduct($store_id, array(
					'asin'        => $asin,
					'title'       => $title,
					'features'    => (array)($post['features'] ?? array()),
					'price'       => $price,
					'image_url'   => trim(html_entity_decode((string)($post['image'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'url'         => $url,
					'marketplace' => $settings['module_amazonaffiliate_marketplace'],
					'partner_tag' => $tag,
					'category_id' => $category_id
				));

				$json['product_id'] = $product_id;
				$json['success'] = sprintf($this->language->get('text_imported'), $title, $asin, $product_id);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function syncAll(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));
			$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));
			$res = $this->model()->syncPrices($store_id, $settings);
			if (!empty($res['error'])) {
				$json['error'] = $res['error'];
			} else {
				$json['success'] = sprintf($this->language->get('text_synced'), $res['updated']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('amazonaffiliate_product_btn');
		$this->model_setting_event->addEvent(
			'amazonaffiliate_product_btn',
			'catalog/view/common/footer/after',
			'extension/module/amazonaffiliate/renderButton',
			1,
			25
		);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('amazonaffiliate_product_btn');
	}
}

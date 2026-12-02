<?php
namespace Opencart\Admin\Controller\Extension\Storelocator\Module;
/**
 * Store Locator: settings page. The stores themselves are OpenCart's own locations
 * (System > Localisation > Store Location), so there is no extra table to maintain.
 */
class Storelocator extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/storelocator/module/storelocator';

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['manage_locations'] = $this->url->link('localisation/location', $token);
		$data['add_location'] = $this->url->link('localisation/location.form', $token);

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$defaults = [
			'status'      => 0,
			'locations'   => [],
			'heading'     => [],
			'intro'       => [],
			'footer_link' => 1,
			'near_me'     => 1,
			'map'         => 1,
			'unit'        => 'km',
			'schema'      => 1
		];

		// Config::get() returns '' for settings that were never saved, so read what is actually stored.
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_storelocator');

		foreach ($defaults as $key => $value) {
			$data['module_storelocator_' . $key] = array_key_exists('module_storelocator_' . $key, $saved) ? $saved['module_storelocator_' . $key] : $value;
		}

		foreach (['locations', 'heading', 'intro'] as $key) {
			if (!is_array($data['module_storelocator_' . $key])) {
				$data['module_storelocator_' . $key] = [];
			}
		}

		foreach ($data['languages'] as $language) {
			if (!isset($data['module_storelocator_heading'][$language['language_id']])) {
				$data['module_storelocator_heading'][$language['language_id']] = $this->language->get('text_default_heading');
			}

			if (!isset($data['module_storelocator_intro'][$language['language_id']])) {
				$data['module_storelocator_intro'][$language['language_id']] = $this->language->get('text_default_intro');
			}
		}

		// Every location, with a warning when its geocode can't be used for the map or "near me".
		$this->load->model('localisation/location');

		$data['locations'] = [];

		foreach ($this->model_localisation_location->getLocations(['sort' => 'name']) as $result) {
			// getLocations() only returns id, name and address; the geocode comes from getLocation().
			$location = $this->model_localisation_location->getLocation((int)$result['location_id']);

			$data['locations'][] = [
				'location_id' => $location['location_id'],
				'name'        => $location['name'],
				'address'     => $location['address'],
				'geocode'     => $location['geocode'],
				'geocode_ok'  => (bool)$this->parseGeocode((string)$location['geocode']),
				'edit'        => $this->url->link('localisation/location.form', $token . '&location_id=' . $location['location_id'])
			];
		}

		$data['module_storelocator_locations'] = array_map('intval', $data['module_storelocator_locations']);

		$data['storefront'] = HTTP_CATALOG . 'index.php?route=extension/storelocator/module/storelocator';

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
		}

		$post = $this->request->post;

		$post['module_storelocator_locations'] = array_values(array_unique(array_filter(array_map('intval', (array)($post['module_storelocator_locations'] ?? [])))));
		$post['module_storelocator_unit'] = ($post['module_storelocator_unit'] ?? '') == 'mi' ? 'mi' : 'km';

		foreach ((array)($post['module_storelocator_heading'] ?? []) as $language_id => $heading) {
			if (oc_strlen(trim((string)$heading)) < 1 || oc_strlen((string)$heading) > 64) {
				$json['error']['heading-' . (int)$language_id] = $this->language->get('error_heading');
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning']) && is_array($json['error'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_storelocator', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Core geocode fields are free text. The locator needs "latitude,longitude".
	 */
	private function parseGeocode(string $geocode): array {
		if (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $geocode, $match) && abs((float)$match[1]) <= 90 && abs((float)$match[2]) <= 180) {
			return [(float)$match[1], (float)$match[2]];
		}

		return [];
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->addEvent([
			'code'        => 'storelocator_footer',
			'description' => 'Store Locator: "Find a store" link in the footer',
			'trigger'     => 'catalog/view/common/footer/before',
			'action'      => 'extension/storelocator/module/storelocator.footer',
			'status'      => 1,
			'sort_order'  => 0
		]);

		// A friendly URL (/store-locator) for every store and language, used when SEO URLs are on.
		$this->load->model('setting/store');
		$this->load->model('localisation/language');
		$this->load->model('design/seo_url');

		$stores = array_merge([['store_id' => 0]], $this->model_setting_store->getStores());

		foreach ($stores as $store) {
			foreach ($this->model_localisation_language->getLanguages() as $language) {
				// Skip a store/language that already uses the keyword, so install never creates a duplicate.
				if (!$this->model_design_seo_url->getSeoUrlByKeyword('store-locator', (int)$store['store_id'], (int)$language['language_id'])) {
					$this->model_design_seo_url->addSeoUrl('route', 'extension/storelocator/module/storelocator', 'store-locator', (int)$store['store_id'], (int)$language['language_id']);
				}
			}
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('storelocator_footer');

		$this->load->model('design/seo_url');

		$this->model_design_seo_url->deleteSeoUrlsByKeyValue('route', 'extension/storelocator/module/storelocator');
	}
}

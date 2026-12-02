<?php
namespace Opencart\Catalog\Controller\Extension\Storelocator\Module;
/**
 * Store Locator: a "Find a store" page built from OpenCart's own locations, with search,
 * "use my location" sorting (done in the browser), an OpenStreetMap map and Store structured data.
 */
class Storelocator extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/storelocator/module/storelocator';

	private function text(string $key): string {
		$value = $this->config->get('module_storelocator_' . $key);
		$value = is_array($value) ? (string)($value[$this->config->get('config_language_id')] ?? '') : '';

		return html_entity_decode($value, ENT_QUOTES, 'UTF-8');
	}

	/**
	 * "lat,lng" from a free-text core geocode field, or [] when it isn't usable.
	 */
	private function parseGeocode(string $geocode): array {
		if (preg_match('/^\s*(-?\d{1,2}(?:\.\d+)?)\s*,\s*(-?\d{1,3}(?:\.\d+)?)\s*$/', $geocode, $match) && abs((float)$match[1]) <= 90 && abs((float)$match[2]) <= 180) {
			return [(float)$match[1], (float)$match[2]];
		}

		return [];
	}

	public function index(): void {
		if (!$this->config->get('module_storelocator_status')) {
			$this->response->redirect($this->url->link('error/not_found', 'language=' . $this->config->get('config_language')));
		}

		$this->load->language($this->route);

		$heading = $this->text('heading') ?: $this->language->get('heading_title');

		$this->document->setTitle(htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'));

		$page_url = $this->url->link($this->route, 'language=' . $this->config->get('config_language'));

		// url->link() returns &amp; for HTML. Structured data needs the plain URL.
		$schema_url = html_entity_decode($page_url, ENT_QUOTES, 'UTF-8');

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', 'language=' . $this->config->get('config_language'))],
			// Core's home crumb is an icon (HTML), so crumbs print unescaped; escape the admin-entered heading here.
			['text' => htmlspecialchars($heading, ENT_QUOTES, 'UTF-8'), 'href' => $page_url]
		];

		$data['heading_title'] = $heading;
		$data['intro'] = $this->text('intro');
		$data['near_me'] = (bool)$this->config->get('module_storelocator_near_me');
		$data['map'] = (bool)$this->config->get('module_storelocator_map');
		$data['unit'] = $this->config->get('module_storelocator_unit') == 'mi' ? 'mi' : 'km';

		$this->load->model('extension/storelocator/module/storelocator');
		$this->load->model('tool/image');

		$data['stores'] = [];
		$schema = [];

		foreach ($this->model_extension_storelocator_module_storelocator->getLocations((array)$this->config->get('module_storelocator_locations')) as $location) {
			$name = html_entity_decode($location['name'], ENT_QUOTES, 'UTF-8');
			$address = html_entity_decode($location['address'], ENT_QUOTES, 'UTF-8');
			$telephone = html_entity_decode((string)$location['telephone'], ENT_QUOTES, 'UTF-8');
			$geo = $this->parseGeocode(html_entity_decode((string)$location['geocode'], ENT_QUOTES, 'UTF-8'));

			$image = '';

			if ($location['image'] && is_file(DIR_IMAGE . html_entity_decode($location['image'], ENT_QUOTES, 'UTF-8'))) {
				$image = $this->model_tool_image->resize(html_entity_decode($location['image'], ENT_QUOTES, 'UTF-8'), 400, 260);
			}

			// Directions open the visitor's map app; coordinates are exact, the address is the fallback.
			$destination = $geo ? $geo[0] . ',' . $geo[1] : preg_replace('/\s+/', ' ', $address);

			$data['stores'][] = [
				'id'         => (int)$location['location_id'],
				'name'       => $name,
				'address'    => $address,
				'telephone'  => $telephone,
				'tel'        => preg_replace('/[^\d+]/', '', $telephone),
				'open'       => html_entity_decode((string)$location['open'], ENT_QUOTES, 'UTF-8'),
				'comment'    => html_entity_decode((string)$location['comment'], ENT_QUOTES, 'UTF-8'),
				'image'      => $image,
				'lat'        => $geo ? $geo[0] : '',
				'lng'        => $geo ? $geo[1] : '',
				'directions' => 'https://www.google.com/maps/dir/?api=1&destination=' . rawurlencode($destination),
				'search'     => oc_strtolower($name . ' ' . $address)
			];

			$store = [
				'@type'   => 'Store',
				'@id'     => $schema_url . '#store-' . (int)$location['location_id'],
				'name'    => $name,
				'address' => preg_replace('/\s*\n\s*/', ', ', trim($address)),
				'url'     => $schema_url . '#store-' . (int)$location['location_id']
			];

			if ($telephone !== '') {
				$store['telephone'] = $telephone;
			}

			if ($geo) {
				$store['geo'] = ['@type' => 'GeoCoordinates', 'latitude' => $geo[0], 'longitude' => $geo[1]];
			}

			if ($image) {
				$store['image'] = $image;
			}

			$schema[] = $store;
		}

		$data['schema'] = '';

		if ($this->config->get('module_storelocator_schema') && $schema) {
			$data['schema'] = json_encode(['@context' => 'https://schema.org', '@graph' => $schema], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP);
		}

		$data['has_map'] = $data['map'] && array_filter(array_column($data['stores'], 'lat'), 'is_float');

		$data['labels'] = json_encode([
			'unit'    => $data['unit'],
			'away'    => $this->language->get('text_away'),
			'locating'=> $this->language->get('text_locating'),
			'denied'  => $this->language->get('text_denied'),
			'nearest' => $this->language->get('text_nearest'),
			'none'    => $this->language->get('text_no_match')
		], JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT);

		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');
		$data['header'] = $this->load->controller('common/header');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * Event: catalog/view/common/footer/before. Adds "Find a store" to the footer's Information links.
	 */
	public function footer(string &$route, array &$args): void {
		if (!$this->config->get('module_storelocator_status') || !$this->config->get('module_storelocator_footer_link')) {
			return;
		}

		$this->load->language($this->route, 'storelocator');

		$args['informations'][] = [
			'information_id' => 0,
			'title'          => htmlspecialchars($this->text('heading') ?: $this->language->get('storelocator_heading_title'), ENT_QUOTES, 'UTF-8'),
			'href'           => $this->url->link($this->route, 'language=' . $this->config->get('config_language'))
		];
	}
}

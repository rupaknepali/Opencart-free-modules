<?php
namespace Opencart\Catalog\Controller\Extension\Addressautocomplete\Module;

class Addressautocomplete extends \Opencart\System\Engine\Controller {
	public function onFooterAfter(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_addressautocomplete_status')) {
			return;
		}

		$current_route = (string)($this->request->get['route'] ?? '');
		$enable_checkout = (bool)$this->config->get('module_addressautocomplete_checkout');
		$enable_account  = (bool)$this->config->get('module_addressautocomplete_account');

		$is_checkout = $enable_checkout && strpos($current_route, 'checkout/checkout') === 0;
		$is_account  = $enable_account && strpos($current_route, 'account/address') === 0;

		if (!$is_checkout && !$is_account) {
			return;
		}

		$provider    = (string)($this->config->get('module_addressautocomplete_provider') ?: 'osm');
		$google_key  = trim((string)$this->config->get('module_addressautocomplete_google_api_key'));
		$countries   = trim((string)$this->config->get('module_addressautocomplete_countries'));
		$geolocation = (bool)$this->config->get('module_addressautocomplete_geolocation');

		if ($provider === 'google' && $google_key === '') {
			$provider = 'osm';
		}

		$config = [
			'provider'    => $provider,
			'googleKey'   => $provider === 'google' ? $google_key : '',
			'countries'   => $countries !== '' ? array_values(array_filter(explode(',', strtolower($countries)))) : [],
			'geolocation' => $geolocation,
			'resolveUrl'  => str_replace('&amp;', '&', $this->url->link('extension/addressautocomplete/module/addressautocomplete.resolve', 'language=' . $this->config->get('config_language'))),
			'labels'      => [
				'useLocation'  => 'Use my location',
				'locating'     => 'Locating...',
				'searching'    => 'Searching addresses...',
				'poweredByOsm' => 'Address suggestions by OpenStreetMap',
				'noResults'    => 'No matching address found',
				'geoFailed'    => 'Unable to detect your location'
			]
		];

		$base_url = defined('HTTP_SERVER') ? HTTP_SERVER : '';
		$script_src = $base_url . 'extension/addressautocomplete/catalog/view/javascript/addressautocomplete.js';
		$snippet = "\n<style>"
			. ".oc-aac-wrap{position:relative}"
			. ".oc-aac-list{position:absolute;left:0;right:0;top:100%;z-index:1060;background:#fff;border:1px solid #ced4da;border-top:0;border-radius:0 0 .375rem .375rem;box-shadow:0 6px 18px rgba(0,0,0,.12);max-height:240px;overflow-y:auto;margin:0;padding:0;list-style:none}"
			. ".oc-aac-item{padding:8px 12px;cursor:pointer;font-size:13px;line-height:1.35;border-bottom:1px solid #f1f3f5;color:#212529}"
			. ".oc-aac-item:hover,.oc-aac-item.active{background:#f0f6ff;color:#0d6efd}"
			. ".oc-aac-credit{padding:5px 12px;font-size:11px;color:#6c757d;background:#f8f9fa;text-align:right}"
			. ".oc-aac-geo-btn{margin-top:6px;display:inline-flex;align-items:center;gap:5px;font-size:12px}"
			. "</style>"
			. "<script>window.ocAddressAutocompleteConfig=" . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP) . ";</script>"
			. "<script src=\"" . htmlspecialchars($script_src, ENT_QUOTES, 'UTF-8') . "\" defer></script>\n";

		if (stripos($output, '</body>') !== false) {
			$output = str_ireplace('</body>', $snippet . '</body>', $output);
		} else {
			$output .= $snippet;
		}
	}

	public function resolve(): void {
		$iso2       = strtoupper(trim((string)($this->request->get['iso_code_2'] ?? '')));
		$country_in = trim((string)($this->request->get['country'] ?? ''));
		$state_in   = trim((string)($this->request->get['state'] ?? ''));
		$state_code = strtoupper(trim((string)($this->request->get['state_code'] ?? '')));

		$country_id = 0;
		$zone_id    = 0;

		if ($iso2 !== '') {
			$q = $this->db->query("SELECT `country_id` FROM `" . DB_PREFIX . "country` WHERE `iso_code_2` = '" . $this->db->escape($iso2) . "' AND `status` = '1' LIMIT 1");
			if ($q->num_rows) {
				$country_id = (int)$q->row['country_id'];
			}
		}

		if ($country_id === 0 && $country_in !== '') {
			$q = $this->db->query("SELECT `country_id` FROM `" . DB_PREFIX . "country` WHERE LOWER(`name`) = LOWER('" . $this->db->escape($country_in) . "') AND `status` = '1' LIMIT 1");
			if ($q->num_rows) {
				$country_id = (int)$q->row['country_id'];
			}
		}

		if ($country_id > 0 && ($state_code !== '' || $state_in !== '')) {
			if ($state_code !== '') {
				$zq = $this->db->query("SELECT `zone_id` FROM `" . DB_PREFIX . "zone` WHERE `country_id` = '" . (int)$country_id . "' AND UPPER(`code`) = '" . $this->db->escape($state_code) . "' AND `status` = '1' LIMIT 1");
				if ($zq->num_rows) {
					$zone_id = (int)$zq->row['zone_id'];
				}
			}

			if ($zone_id === 0 && $state_in !== '') {
				$zq = $this->db->query("SELECT `zone_id` FROM `" . DB_PREFIX . "zone` WHERE `country_id` = '" . (int)$country_id . "' AND LOWER(`name`) = LOWER('" . $this->db->escape($state_in) . "') AND `status` = '1' LIMIT 1");
				if ($zq->num_rows) {
					$zone_id = (int)$zq->row['zone_id'];
				}
			}

			if ($zone_id === 0 && $state_in !== '') {
				$zq = $this->db->query("SELECT `zone_id` FROM `" . DB_PREFIX . "zone` WHERE `country_id` = '" . (int)$country_id . "' AND LOWER(`name`) LIKE '%" . $this->db->escape(strtolower($state_in)) . "%' AND `status` = '1' LIMIT 1");
				if ($zq->num_rows) {
					$zone_id = (int)$zq->row['zone_id'];
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'country_id' => $country_id,
			'zone_id'    => $zone_id
		]));
	}
}

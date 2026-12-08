<?php
/**
 * Prime Membership shipping for OpenCart 3.0.x: a shipping method only active Prime members see.
 *
 * Rates are rows of "cart subtotal from" + "cost": the row with the highest subtotal the cart reaches
 * is used. Cost 0 = free shipping. One row from 0 = one fixed member rate for every order.
 */
class ControllerExtensionShippingPrimemember extends Controller {
	private $route = 'extension/shipping/primemember';

	private $defaults = array(
		'shipping_primemember_status'       => 0,
		'shipping_primemember_title'        => 'Prime member shipping',
		'shipping_primemember_rates'        => array(),
		'shipping_primemember_exclusive'    => 0,
		'shipping_primemember_tax_class_id' => 0,
		'shipping_primemember_geo_zone_id'  => 0,
		'shipping_primemember_sort_order'   => 0
	);

	public function index() {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['save'] = html_entity_decode($this->url->link($this->route . '/save', $token, true), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=shipping', true);
		$data['module'] = $this->url->link('extension/module/primemember', $token, true);

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('shipping_primemember');

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		$data['shipping_primemember_rates'] = array_values((array)$data['shipping_primemember_rates']);

		$this->load->model('localisation/tax_class');

		$data['tax_classes'] = $this->model_localisation_tax_class->getTaxClasses();

		$this->load->model('localisation/geo_zone');

		$data['geo_zones'] = $this->model_localisation_geo_zone->getGeoZones();

		$data['currency'] = $this->config->get('config_currency');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;
		$rates = array();

		foreach (isset($post['shipping_primemember_rates']) ? (array)$post['shipping_primemember_rates'] : array() as $key => $rate) {
			if (!isset($rate['min'], $rate['cost']) || !is_numeric($rate['min']) || (float)$rate['min'] < 0 || !is_numeric($rate['cost']) || (float)$rate['cost'] < 0) {
				$json['error']['rate-' . $key] = $this->language->get('error_rate');
			}

			$rates[] = array('min' => isset($rate['min']) ? (float)$rate['min'] : 0, 'cost' => isset($rate['cost']) ? (float)$rate['cost'] : 0);
		}

		if (!$rates) {
			$json['error']['warning'] = $this->language->get('error_rates');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			usort($rates, function ($a, $b) {
				return $a['min'] == $b['min'] ? 0 : ($a['min'] < $b['min'] ? -1 : 1);
			});

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('shipping_primemember', array(
				'shipping_primemember_status'       => (int)!empty($post['shipping_primemember_status']),
				'shipping_primemember_title'        => isset($post['shipping_primemember_title']) ? trim($post['shipping_primemember_title']) : '',
				'shipping_primemember_rates'        => $rates,
				'shipping_primemember_exclusive'    => (int)!empty($post['shipping_primemember_exclusive']),
				'shipping_primemember_tax_class_id' => isset($post['shipping_primemember_tax_class_id']) ? (int)$post['shipping_primemember_tax_class_id'] : 0,
				'shipping_primemember_geo_zone_id'  => isset($post['shipping_primemember_geo_zone_id']) ? (int)$post['shipping_primemember_geo_zone_id'] : 0,
				'shipping_primemember_sort_order'   => isset($post['shipping_primemember_sort_order']) ? (int)$post['shipping_primemember_sort_order'] : 0
			));

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

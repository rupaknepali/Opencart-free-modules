<?php
namespace Opencart\Admin\Controller\Extension\Primemember\Shipping;
/**
 * Prime Membership shipping: a shipping method only active Prime members see.
 *
 * Rates are rows of "cart subtotal from" + "cost": the row with the highest subtotal the cart reaches
 * is used. Cost 0 = free shipping. One row from 0 = one fixed member rate for every order.
 */
class Primemember extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/primemember/shipping/primemember';

	private array $defaults = [
		'shipping_primemember_status'       => 0,
		'shipping_primemember_title'        => 'Prime member shipping',
		'shipping_primemember_rates'        => [],
		'shipping_primemember_exclusive'    => 0,
		'shipping_primemember_tax_class_id' => 0,
		'shipping_primemember_geo_zone_id'  => 0,
		'shipping_primemember_sort_order'   => 0
	];

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=shipping')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=shipping');
		$data['module'] = $this->url->link('extension/primemember/module/primemember', $token);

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

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$rates = [];

		foreach ((array)($this->request->post['shipping_primemember_rates'] ?? []) as $key => $rate) {
			if (!is_numeric($rate['min'] ?? '') || (float)$rate['min'] < 0 || !is_numeric($rate['cost'] ?? '') || (float)$rate['cost'] < 0) {
				$json['error']['rate-' . $key] = $this->language->get('error_rate');
			}

			$rates[] = ['min' => (float)($rate['min'] ?? 0), 'cost' => (float)($rate['cost'] ?? 0)];
		}

		if (!$rates) {
			$json['error']['warning'] = $this->language->get('error_rates');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			usort($rates, fn($a, $b) => $a['min'] <=> $b['min']);

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('shipping_primemember', [
				'shipping_primemember_status'       => (int)!empty($this->request->post['shipping_primemember_status']),
				'shipping_primemember_title'        => trim((string)($this->request->post['shipping_primemember_title'] ?? '')),
				'shipping_primemember_rates'        => $rates,
				'shipping_primemember_exclusive'    => (int)!empty($this->request->post['shipping_primemember_exclusive']),
				'shipping_primemember_tax_class_id' => (int)($this->request->post['shipping_primemember_tax_class_id'] ?? 0),
				'shipping_primemember_geo_zone_id'  => (int)($this->request->post['shipping_primemember_geo_zone_id'] ?? 0),
				'shipping_primemember_sort_order'   => (int)($this->request->post['shipping_primemember_sort_order'] ?? 0)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/setting');

		if (!$this->model_setting_setting->getSetting('shipping_primemember')) {
			$this->model_setting_setting->editSetting('shipping_primemember', ['shipping_primemember_status' => 1, 'shipping_primemember_rates' => [['min' => 50, 'cost' => 0]]]);
		}
	}
}

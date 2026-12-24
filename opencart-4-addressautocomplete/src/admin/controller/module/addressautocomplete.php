<?php
namespace Opencart\Admin\Controller\Extension\Addressautocomplete\Module;

class Addressautocomplete extends \Opencart\System\Engine\Controller {
	public function index(): void {
		$this->load->language('extension/addressautocomplete/module/addressautocomplete');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/addressautocomplete/module/addressautocomplete', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/addressautocomplete/module/addressautocomplete.save', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module');

		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('module_addressautocomplete');

		$defaults = [
			'module_addressautocomplete_status'         => 0,
			'module_addressautocomplete_provider'       => 'osm',
			'module_addressautocomplete_google_api_key' => '',
			'module_addressautocomplete_countries'      => '',
			'module_addressautocomplete_checkout'       => 1,
			'module_addressautocomplete_account'        => 1,
			'module_addressautocomplete_geolocation'    => 1,
		];

		foreach ($defaults as $key => $default) {
			$data[$key] = array_key_exists($key, $settings) ? $settings[$key] : $default;
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/addressautocomplete/module/addressautocomplete', $data));
	}

	public function save(): void {
		$this->load->language('extension/addressautocomplete/module/addressautocomplete');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/addressautocomplete/module/addressautocomplete')) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$provider = (string)($this->request->post['module_addressautocomplete_provider'] ?? 'osm');
		if (!in_array($provider, ['osm', 'google'], true)) {
			$provider = 'osm';
		}

		$google_key = trim((string)($this->request->post['module_addressautocomplete_google_api_key'] ?? ''));
		if ($provider === 'google' && $google_key === '') {
			$json['error']['google_api_key'] = $this->language->get('error_google_key');
		}

		if (!$json) {
			$countries_raw = (string)($this->request->post['module_addressautocomplete_countries'] ?? '');
			$codes = array_filter(array_map(static function ($c) {
				$c = strtoupper(preg_replace('/[^a-zA-Z]/', '', trim($c)));
				return strlen($c) === 2 ? $c : '';
			}, explode(',', $countries_raw)));

			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_addressautocomplete', [
				'module_addressautocomplete_status'         => (int)($this->request->post['module_addressautocomplete_status'] ?? 0),
				'module_addressautocomplete_provider'       => $provider,
				'module_addressautocomplete_google_api_key' => $google_key,
				'module_addressautocomplete_countries'      => implode(',', array_slice($codes, 0, 5)),
				'module_addressautocomplete_checkout'       => (int)($this->request->post['module_addressautocomplete_checkout'] ?? 0),
				'module_addressautocomplete_account'        => (int)($this->request->post['module_addressautocomplete_account'] ?? 0),
				'module_addressautocomplete_geolocation'    => (int)($this->request->post['module_addressautocomplete_geolocation'] ?? 0),
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('addressautocomplete_footer');
		$this->model_setting_event->addEvent([
			'code'        => 'addressautocomplete_footer',
			'description' => 'Inject Address Autocomplete scripts on checkout and account address pages',
			'trigger'     => 'catalog/view/common/footer/after',
			'action'      => 'extension/addressautocomplete/module/addressautocomplete.onFooterAfter',
			'status'      => 1,
			'sort_order'  => 1
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('addressautocomplete_footer');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_addressautocomplete');
	}
}

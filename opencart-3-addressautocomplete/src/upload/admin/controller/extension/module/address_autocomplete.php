<?php
class ControllerExtensionModuleAddressAutocomplete extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/address_autocomplete');
		$this->document->setTitle($this->language->get('heading_title'));
		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$provider = isset($this->request->post['module_address_autocomplete_provider']) ? (string)$this->request->post['module_address_autocomplete_provider'] : 'osm';
			if (!in_array($provider, array('osm', 'google'), true)) {
				$provider = 'osm';
			}

			$countries_raw = isset($this->request->post['module_address_autocomplete_countries']) ? (string)$this->request->post['module_address_autocomplete_countries'] : '';
			$codes = array();
			foreach (explode(',', $countries_raw) as $c) {
				$c = strtoupper(preg_replace('/[^a-zA-Z]/', '', trim($c)));
				if (strlen($c) === 2) {
					$codes[] = $c;
				}
			}

			$this->model_setting_setting->editSetting('module_address_autocomplete', array(
				'module_address_autocomplete_status'         => isset($this->request->post['module_address_autocomplete_status']) ? (int)$this->request->post['module_address_autocomplete_status'] : 0,
				'module_address_autocomplete_provider'       => $provider,
				'module_address_autocomplete_google_api_key' => isset($this->request->post['module_address_autocomplete_google_api_key']) ? trim((string)$this->request->post['module_address_autocomplete_google_api_key']) : '',
				'module_address_autocomplete_countries'      => implode(',', array_slice($codes, 0, 5)),
				'module_address_autocomplete_checkout'       => isset($this->request->post['module_address_autocomplete_checkout']) ? (int)$this->request->post['module_address_autocomplete_checkout'] : 0,
				'module_address_autocomplete_account'        => isset($this->request->post['module_address_autocomplete_account']) ? (int)$this->request->post['module_address_autocomplete_account'] : 0,
				'module_address_autocomplete_geolocation'    => isset($this->request->post['module_address_autocomplete_geolocation']) ? (int)$this->request->post['module_address_autocomplete_geolocation'] : 0,
			));

			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_google_key'] = isset($this->error['google_key']) ? $this->error['google_key'] : '';

		$data['breadcrumbs'] = array();
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)
		);
		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/address_autocomplete', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/module/address_autocomplete', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);

		$settings = $this->model_setting_setting->getSetting('module_address_autocomplete');
		$defaults = array(
			'module_address_autocomplete_status'         => 0,
			'module_address_autocomplete_provider'       => 'osm',
			'module_address_autocomplete_google_api_key' => '',
			'module_address_autocomplete_countries'      => '',
			'module_address_autocomplete_checkout'       => 1,
			'module_address_autocomplete_account'        => 1,
			'module_address_autocomplete_geolocation'    => 1,
		);

		foreach ($defaults as $key => $default) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (array_key_exists($key, $settings)) {
				$data[$key] = $settings[$key];
			} else {
				$data[$key] = $default;
			}
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/address_autocomplete', $data));
	}

	public function install() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('address_autocomplete_footer');
		$this->model_setting_event->addEvent(
			'address_autocomplete_footer',
			'catalog/view/common/footer/after',
			'extension/module/address_autocomplete/onFooterAfter'
		);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('address_autocomplete_footer');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_address_autocomplete');
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/address_autocomplete')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$provider = isset($this->request->post['module_address_autocomplete_provider']) ? (string)$this->request->post['module_address_autocomplete_provider'] : 'osm';
		$google_key = isset($this->request->post['module_address_autocomplete_google_api_key']) ? trim((string)$this->request->post['module_address_autocomplete_google_api_key']) : '';
		if ($provider === 'google' && $google_key === '') {
			$this->error['google_key'] = $this->language->get('error_google_key');
		}

		return !$this->error;
	}
}

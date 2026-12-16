<?php
/**
 * Auto Currency by Country for OpenCart 3: settings, a preview of what your own request detects, and the
 * country list.
 */
class ControllerExtensionModuleAutocurrency extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_autocurrency_status'          => 0,
			'module_autocurrency_header'          => 'CF-IPCountry',
			'module_autocurrency_accept_language' => 1,
			'module_autocurrency_skip_bots'       => 1,
			'module_autocurrency_fallback'        => '',
			'module_autocurrency_rules'           => ''
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_autocurrency');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/autocurrency');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_autocurrency', array(
				'module_autocurrency_status'          => (int)!empty($post['module_autocurrency_status']),
				'module_autocurrency_header'          => trim((string)$post['module_autocurrency_header']),
				'module_autocurrency_accept_language' => (int)!empty($post['module_autocurrency_accept_language']),
				'module_autocurrency_skip_bots'       => (int)!empty($post['module_autocurrency_skip_bots']),
				'module_autocurrency_fallback'        => preg_replace('/[^A-Z]/', '', strtoupper(isset($post['module_autocurrency_fallback']) ? (string)$post['module_autocurrency_fallback'] : '')),
				'module_autocurrency_rules'           => mb_substr(strtoupper(trim(html_entity_decode((string)$post['module_autocurrency_rules'], ENT_QUOTES, 'UTF-8'))), 0, 2000)
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/autocurrency', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/autocurrency', $token, true))
		);

		foreach (array('warning', 'header', 'rules') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/autocurrency', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults()) as $key) {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			}
		}

		$this->load->model('localisation/currency');

		$data['currencies'] = array();

		$enabled = array();

		foreach ($this->model_localisation_currency->getCurrencies() as $currency) {
			if ($currency['status']) {
				$data['currencies'][] = array('code' => $currency['code'], 'title' => $currency['title']);

				$enabled[] = $currency['code'];
			}
		}

		$this->load->model('extension/module/autocurrency');

		$model = $this->model_extension_module_autocurrency;

		// What your own browser would get.
		list($country, $source) = $model->getCountry((string)$data['module_autocurrency_header'], (bool)$data['module_autocurrency_accept_language']);

		$code = $model->getCurrency($country, (string)$data['module_autocurrency_rules'], $enabled);

		$data['preview_country'] = $country ?: $this->language->get('text_unknown');
		$data['preview_source'] = $source ? $this->language->get('text_source_' . $source) : '-';
		$data['preview_currency'] = $code ?: ($data['module_autocurrency_fallback'] ?: $this->config->get('config_currency')) . ' ' . $this->language->get('text_no_match');

		$data['map'] = array();

		foreach ($model->getMap() as $currency_code => $countries) {
			$data['map'][] = array(
				'code'      => $currency_code,
				'countries' => str_replace(',', ', ', $countries),
				'enabled'   => in_array($currency_code, $enabled)
			);
		}

		$data['text_default'] = sprintf($this->language->get('text_default'), $this->config->get('config_currency'));

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/autocurrency', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/autocurrency')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$header = isset($post['module_autocurrency_header']) ? trim((string)$post['module_autocurrency_header']) : '';

		if (!preg_match('/^[A-Za-z0-9-]{0,64}$/', $header)) {
			$this->error['header'] = $this->language->get('error_header');
		}

		$rules = isset($post['module_autocurrency_rules']) ? html_entity_decode((string)$post['module_autocurrency_rules'], ENT_QUOTES, 'UTF-8') : '';

		foreach (preg_split('/\r?\n/', $rules, -1, PREG_SPLIT_NO_EMPTY) as $line) {
			if (trim($line) !== '' && !preg_match('/^\s*[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*\s*=\s*[A-Za-z]{3}\s*$/', $line)) {
				$this->error['rules'] = sprintf($this->language->get('error_rules'), htmlspecialchars($line, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('autocurrency');
		$this->model_setting_event->addEvent('autocurrency', 'catalog/controller/*/before', 'extension/module/autocurrency/startup');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('autocurrency');
	}
}

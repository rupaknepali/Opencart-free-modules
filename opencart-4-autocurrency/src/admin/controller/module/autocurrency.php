<?php
namespace Opencart\Admin\Controller\Extension\Autocurrency\Module;
/**
 * Auto Currency by Country: settings, a preview of what your own request detects, and the country list.
 */
class Autocurrency extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/autocurrency/module/autocurrency';

	private function defaults(): array {
		return [
			'module_autocurrency_status'          => 0,
			'module_autocurrency_header'          => 'CF-IPCountry',
			'module_autocurrency_accept_language' => 1,
			'module_autocurrency_skip_bots'       => 1,
			'module_autocurrency_fallback'        => '',
			'module_autocurrency_rules'           => ''
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_autocurrency');

		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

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

		$data += $this->setting();

		$this->load->model('localisation/currency');

		$data['currencies'] = [];

		$enabled = [];

		foreach ($this->model_localisation_currency->getCurrencies() as $currency) {
			if ($currency['status']) {
				$data['currencies'][] = ['code' => $currency['code'], 'title' => $currency['title']];

				$enabled[] = $currency['code'];
			}
		}

		$this->load->model('extension/autocurrency/module/autocurrency');

		$model = $this->model_extension_autocurrency_module_autocurrency;

		// What your own browser would get.
		[$country, $source] = $model->getCountry((string)$data['module_autocurrency_header'], (bool)$data['module_autocurrency_accept_language']);

		$code = $model->getCurrency($country, (string)$data['module_autocurrency_rules'], $enabled);

		$data['preview_country'] = $country ?: $this->language->get('text_unknown');
		$data['preview_source'] = $source ? $this->language->get('text_source_' . $source) : '-';
		$data['preview_currency'] = $code ?: ($data['module_autocurrency_fallback'] ?: $this->config->get('config_currency')) . ' ' . $this->language->get('text_no_match');

		$data['map'] = [];

		foreach ($model->getMap() as $currency_code => $countries) {
			$data['map'][] = [
				'code'      => $currency_code,
				'countries' => str_replace(',', ', ', $countries),
				'enabled'   => in_array($currency_code, $enabled)
			];
		}

		$data['config_currency'] = $this->config->get('config_currency');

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

		$post = $this->request->post;

		$header = trim((string)($post['module_autocurrency_header'] ?? ''));

		if (!preg_match('/^[A-Za-z0-9-]{0,64}$/', $header)) {
			$json['error']['header'] = $this->language->get('error_header');
		}

		$rules = trim(html_entity_decode((string)($post['module_autocurrency_rules'] ?? ''), ENT_QUOTES, 'UTF-8'));

		foreach (preg_split('/\r?\n/', $rules, -1, PREG_SPLIT_NO_EMPTY) as $line) {
			if (trim($line) !== '' && !preg_match('/^\s*[A-Za-z]{2}(\s*,\s*[A-Za-z]{2})*\s*=\s*[A-Za-z]{3}\s*$/', $line)) {
				$json['error']['rules'] = sprintf($this->language->get('error_rules'), htmlspecialchars($line, ENT_QUOTES, 'UTF-8'));

				break;
			}
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_autocurrency', [
				'module_autocurrency_status'          => (int)!empty($post['module_autocurrency_status']),
				'module_autocurrency_header'          => $header,
				'module_autocurrency_accept_language' => (int)!empty($post['module_autocurrency_accept_language']),
				'module_autocurrency_skip_bots'       => (int)!empty($post['module_autocurrency_skip_bots']),
				'module_autocurrency_fallback'        => preg_replace('/[^A-Z]/', '', strtoupper((string)($post['module_autocurrency_fallback'] ?? ''))),
				'module_autocurrency_rules'           => mb_substr(strtoupper($rules), 0, 2000)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('autocurrency');

		$this->model_setting_startup->addStartup([
			'code'        => 'autocurrency',
			'description' => 'Auto Currency by Country: pick the currency on the first visit',
			'action'      => 'catalog/extension/autocurrency/module/autocurrency.startup',
			'status'      => 1,
			// Before other startup actions, so a page cache keyed on the currency sees the new one.
			'sort_order'  => -10
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('autocurrency');
	}
}

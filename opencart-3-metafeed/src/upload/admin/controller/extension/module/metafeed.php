<?php
/**
 * Meta Catalog Feed for OpenCart 3: settings, the feed URL and a check of products that will be left out.
 */
class ControllerExtensionModuleMetafeed extends Controller {
	private $error = array();

	private function defaults(): array {
		return array(
			'module_metafeed_status'       => 0,
			'module_metafeed_key'          => '',
			'module_metafeed_currency'     => $this->config->get('config_currency'),
			'module_metafeed_tax'          => (int)$this->config->get('config_tax'),
			'module_metafeed_out_of_stock' => 1,
			'module_metafeed_condition'    => 'new',
			'module_metafeed_brand'        => '',
			'module_metafeed_category'     => '',
			'module_metafeed_cache'        => 60
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_metafeed');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/metafeed');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;

			$condition = isset($post['module_metafeed_condition']) ? (string)$post['module_metafeed_condition'] : 'new';

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_metafeed', array(
				'module_metafeed_status'       => (int)!empty($post['module_metafeed_status']),
				'module_metafeed_key'          => trim((string)$post['module_metafeed_key']),
				'module_metafeed_currency'     => preg_replace('/[^A-Z]/', '', isset($post['module_metafeed_currency']) ? (string)$post['module_metafeed_currency'] : ''),
				'module_metafeed_tax'          => (int)!empty($post['module_metafeed_tax']),
				'module_metafeed_out_of_stock' => (int)!empty($post['module_metafeed_out_of_stock']),
				'module_metafeed_condition'    => in_array($condition, array('new', 'refurbished', 'used')) ? $condition : 'new',
				'module_metafeed_brand'        => mb_substr(trim(html_entity_decode(isset($post['module_metafeed_brand']) ? (string)$post['module_metafeed_brand'] : '', ENT_QUOTES, 'UTF-8')), 0, 100),
				'module_metafeed_category'     => mb_substr(trim(html_entity_decode(isset($post['module_metafeed_category']) ? (string)$post['module_metafeed_category'] : '', ENT_QUOTES, 'UTF-8')), 0, 250),
				'module_metafeed_cache'        => (int)$post['module_metafeed_cache']
			));

			// Settings changed, so the cached feed is out of date.
			foreach (glob(DIR_CACHE . 'metafeed.*.csv') ?: array() as $file) {
				@unlink($file);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/metafeed', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/metafeed', $token, true))
		);

		foreach (array('warning', 'key', 'cache') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/metafeed', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			foreach (array_keys($this->defaults()) as $key) {
				$data[$key] = isset($this->request->post[$key]) ? $this->request->post[$key] : '';
			}
		}

		// A key keeps the feed URL private. One is made the first time the page opens.
		if ($data['module_metafeed_key'] === '') {
			$data['module_metafeed_key'] = bin2hex(random_bytes(12));
		}

		$data['feed_url'] = HTTP_CATALOG . 'index.php?route=extension/module/metafeed/feed&key=' . $data['module_metafeed_key'];

		$this->load->model('localisation/currency');

		$data['currencies'] = array_filter($this->model_localisation_currency->getCurrencies(), fn($currency) => (bool)$currency['status']);

		$data['conditions'] = array('new', 'refurbished', 'used');

		$this->load->model('extension/module/metafeed');

		$report = $this->model_extension_module_metafeed->getReport((bool)$data['module_metafeed_out_of_stock']);

		foreach (array('image', 'price', 'stock', 'small') as $type) {
			foreach ($report[$type] as &$item) {
				$item['href'] = $this->url->link('catalog/product/edit', $token . '&product_id=' . $item['product_id'], true);
			}

			unset($item);
		}

		$data['report'] = $report;

		$data['text_summary'] = sprintf($this->language->get('text_summary'), $report['included'], $report['total'], $report['gtin']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/metafeed', $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/metafeed')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		if (!preg_match('/^[A-Za-z0-9]{16,64}$/', isset($post['module_metafeed_key']) ? trim((string)$post['module_metafeed_key']) : '')) {
			$this->error['key'] = $this->language->get('error_key');
		}

		$cache = isset($post['module_metafeed_cache']) ? (int)$post['module_metafeed_cache'] : -1;

		if ($cache < 0 || $cache > 1440) {
			$this->error['cache'] = $this->language->get('error_cache');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function uninstall(): void {
		foreach (glob(DIR_CACHE . 'metafeed.*.csv') ?: array() as $file) {
			@unlink($file);
		}
	}
}

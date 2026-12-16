<?php
namespace Opencart\Admin\Controller\Extension\Metafeed\Module;
/**
 * Meta Catalog Feed: settings, the feed URL and a check of products that will be left out.
 */
class Metafeed extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/metafeed/module/metafeed';

	private function defaults(): array {
		return [
			'module_metafeed_status'       => 0,
			'module_metafeed_key'          => '',
			'module_metafeed_currency'     => $this->config->get('config_currency'),
			'module_metafeed_tax'          => (int)$this->config->get('config_tax'),
			'module_metafeed_out_of_stock' => 1,
			'module_metafeed_condition'    => 'new',
			'module_metafeed_brand'        => '',
			'module_metafeed_category'     => '',
			'module_metafeed_cache'        => 60
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_metafeed');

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

		// A key keeps the feed URL private. One is made the first time the page opens.
		if ($data['module_metafeed_key'] === '') {
			$data['module_metafeed_key'] = bin2hex(random_bytes(12));
		}

		$data['feed_url'] = HTTP_CATALOG . 'index.php?route=extension/metafeed/module/metafeed.feed&key=' . $data['module_metafeed_key'];

		$this->load->model('localisation/currency');

		$data['currencies'] = array_filter($this->model_localisation_currency->getCurrencies(), fn($currency) => (bool)$currency['status']);

		$data['conditions'] = ['new', 'refurbished', 'used'];

		$this->load->model('extension/metafeed/module/metafeed');

		$report = $this->model_extension_metafeed_module_metafeed->getReport((bool)$data['module_metafeed_out_of_stock']);

		$data['report'] = $report;

		foreach (['image', 'price', 'stock', 'small'] as $type) {
			foreach ($data['report'][$type] as &$item) {
				$item['href'] = $this->url->link('catalog/product.form', $token . '&product_id=' . $item['product_id']);
			}

			unset($item);
		}

		$data['text_summary'] = sprintf($this->language->get('text_summary'), $report['included'], $report['total'], $report['gtin']);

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

		$key = trim((string)($post['module_metafeed_key'] ?? ''));

		if (!preg_match('/^[A-Za-z0-9]{16,64}$/', $key)) {
			$json['error']['key'] = $this->language->get('error_key');
		}

		$cache = (int)($post['module_metafeed_cache'] ?? 0);

		if ($cache < 0 || $cache > 1440) {
			$json['error']['cache'] = $this->language->get('error_cache');
		}

		$condition = (string)($post['module_metafeed_condition'] ?? 'new');

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_metafeed', [
				'module_metafeed_status'       => (int)!empty($post['module_metafeed_status']),
				'module_metafeed_key'          => $key,
				'module_metafeed_currency'     => preg_replace('/[^A-Z]/', '', (string)($post['module_metafeed_currency'] ?? '')),
				'module_metafeed_tax'          => (int)!empty($post['module_metafeed_tax']),
				'module_metafeed_out_of_stock' => (int)!empty($post['module_metafeed_out_of_stock']),
				'module_metafeed_condition'    => in_array($condition, ['new', 'refurbished', 'used']) ? $condition : 'new',
				'module_metafeed_brand'        => mb_substr(trim(html_entity_decode((string)($post['module_metafeed_brand'] ?? ''), ENT_QUOTES, 'UTF-8')), 0, 100),
				'module_metafeed_category'     => mb_substr(trim(html_entity_decode((string)($post['module_metafeed_category'] ?? ''), ENT_QUOTES, 'UTF-8')), 0, 250),
				'module_metafeed_cache'        => $cache
			]);

			// Settings changed, so the cached feed is out of date.
			foreach (glob(DIR_CACHE . 'metafeed.*.csv') ?: [] as $file) {
				@unlink($file);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function uninstall(): void {
		foreach (glob(DIR_CACHE . 'metafeed.*.csv') ?: [] as $file) {
			@unlink($file);
		}
	}
}

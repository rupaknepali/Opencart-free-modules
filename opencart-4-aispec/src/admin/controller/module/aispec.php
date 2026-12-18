<?php
namespace Opencart\Admin\Controller\Extension\Aispec\Module;
/**
 * Admin Controller for AISpec: settings, scan descriptions, and apply extracted specs to OpenCart attributes.
 */
class Aispec extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aispec/module/aispec';

	private array $defaults = [
		'module_aispec_status'  => 0,
		'module_aispec_mode'    => 'local',
		'module_aispec_api_key' => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aispec_module_aispec;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['scan_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.scan', $token));
		$data['apply_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.apply', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aispec');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aispec_api_key']) !== '';
		$data['module_aispec_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['rows'] = $this->model()->getQueue(25);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$existing = $this->model_setting_setting->getSetting('module_aispec');
			$postedKey = trim(html_entity_decode((string)($post['module_aispec_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aispec_api_key'] ?? '');
			$mode = (string)($post['module_aispec_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aispec', [
				'module_aispec_status'  => (int)!empty($post['module_aispec_status']),
				'module_aispec_mode'    => $mode,
				'module_aispec_api_key' => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function scan(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->scanCatalog();
			$json['success'] = "Scanned catalog descriptions and extracted structured specs for {$cnt} products.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function apply(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->applyAllPending();
			$json['success'] = "Written extracted AI attributes into oc_product_attribute for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->model()->scanCatalog();
	}

	public function uninstall(): void {}
}

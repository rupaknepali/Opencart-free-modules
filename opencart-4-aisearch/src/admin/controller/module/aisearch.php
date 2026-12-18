<?php
namespace Opencart\Admin\Controller\Extension\Aisearch\Module;
/**
 * Admin Controller for AISearch: provider setup, semantic catalog indexing, live query sandbox & logs.
 */
class Aisearch extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aisearch/module/aisearch';

	private array $defaults = [
		'module_aisearch_status'      => 0,
		'module_aisearch_mode'        => 'local',
		'module_aisearch_api_key'     => '',
		'module_aisearch_limit'       => 8,
		'module_aisearch_instant'     => 1,
		'module_aisearch_banner'      => 'AI Semantic Results'
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aisearch_module_aisearch;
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
		$data['rebuild_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.rebuild', $token));
		$data['test_url'] = HTTP_CATALOG . 'index.php?route=extension/aisearch/module/aisearch.query';
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aisearch');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aisearch_api_key']) !== '';
		$data['module_aisearch_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['logs'] = $this->model()->getRecentLogs(20);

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
			$existing = $this->model_setting_setting->getSetting('module_aisearch');
			$postedKey = trim(html_entity_decode((string)($post['module_aisearch_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aisearch_api_key'] ?? '');
			$mode = (string)($post['module_aisearch_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}

			$this->model_setting_setting->editSetting('module_aisearch', [
				'module_aisearch_status'  => (int)!empty($post['module_aisearch_status']),
				'module_aisearch_mode'    => $mode,
				'module_aisearch_api_key' => $apiKey,
				'module_aisearch_limit'   => max(2, min(24, (int)($post['module_aisearch_limit'] ?? 8))),
				'module_aisearch_instant' => (int)!empty($post['module_aisearch_instant']),
				'module_aisearch_banner'  => trim(html_entity_decode((string)($post['module_aisearch_banner'] ?? 'AI Semantic Results'), ENT_QUOTES, 'UTF-8')) ?: 'AI Semantic Results'
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function rebuild(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
			$key = (string)$this->config->get('module_aisearch_api_key');
			$cnt = $this->model()->rebuildIndex($mode, $key);
			$json['success'] = "Indexed {$cnt} active product(s) cleanly.";
			$json['indexed'] = $cnt;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function onProductSave(string &$route, array &$args, mixed &$output): void {
		$pid = isset($args[0]) && is_numeric($args[0]) ? (int)$args[0] : (int)$output;
		if ($pid <= 0) {
			return;
		}
		$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
		$key = (string)$this->config->get('module_aisearch_api_key');
		$this->model()->indexProduct($pid, $mode, $key);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AISearch Semantic & Hybrid Search hook',
				'trigger'     => $ev[0],
				'action'      => $ev[1],
				'status'      => 1,
				'sort_order'  => 2
			]);
		}
		$this->model()->rebuildIndex('local', '');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}

	private function events(): array {
		return [
			'aisearch_header'       => ['catalog/view/common/header/after', 'extension/aisearch/module/aisearch.injectHeader'],
			'aisearch_search_view'  => ['catalog/view/product/search/after', 'extension/aisearch/module/aisearch.injectSearchResults'],
			'aisearch_prod_add'     => ['admin/model/catalog/product.addProduct/after', 'extension/aisearch/module/aisearch.onProductSave'],
			'aisearch_prod_edit'    => ['admin/model/catalog/product.editProduct/after', 'extension/aisearch/module/aisearch.onProductSave']
		];
	}
}

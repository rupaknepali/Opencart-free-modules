<?php
namespace Opencart\Admin\Controller\Extension\Aivisualsearch\Module;
/**
 * Admin Controller for AIVisualSearch: Vision provider config & GD RGB visual catalog indexing.
 */
class Aivisualsearch extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aivisualsearch/module/aivisualsearch';

	private array $defaults = [
		'module_aivisualsearch_status'  => 0,
		'module_aivisualsearch_mode'    => 'local',
		'module_aivisualsearch_api_key' => ''
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aivisualsearch_module_aivisualsearch;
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
		$data['index_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.reindex', $token));
		$data['storefront_url'] = HTTP_CATALOG . 'index.php?route=extension/aivisualsearch/module/aivisualsearch';
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aivisualsearch');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aivisualsearch_api_key']) !== '';
		$data['module_aivisualsearch_api_key'] = '';
		$data['summary'] = $this->model()->getSummary();
		$data['rows'] = $this->model()->getSampleIndex(20);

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
			$existing = $this->model_setting_setting->getSetting('module_aivisualsearch');
			$postedKey = trim(html_entity_decode((string)($post['module_aivisualsearch_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aivisualsearch_api_key'] ?? '');
			$mode = (string)($post['module_aivisualsearch_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aivisualsearch', [
				'module_aivisualsearch_status'  => (int)!empty($post['module_aivisualsearch_status']),
				'module_aivisualsearch_mode'    => $mode,
				'module_aivisualsearch_api_key' => $apiKey
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function reindex(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->rebuildVisualIndex();
			$json['success'] = "Indexed visual RGB signatures & descriptors for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aivisualsearch_header');
		$this->model_setting_event->addEvent([
			'code'        => 'aivisualsearch_header',
			'description' => 'AIVisualSearch Shop-by-Photo header trigger',
			'trigger'     => 'catalog/view/common/header/after',
			'action'      => 'extension/aivisualsearch/module/aivisualsearch.injectHeaderButton',
			'status'      => 1,
			'sort_order'  => 4
		]);
		$this->model()->rebuildVisualIndex();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aivisualsearch_header');
	}
}

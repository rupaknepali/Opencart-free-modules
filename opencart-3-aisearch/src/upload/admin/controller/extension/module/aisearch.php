<?php
class ControllerExtensionModuleAisearch extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aisearch');
		$this->load->model('extension/module/aisearch');
		$this->load->model('setting/setting');
		$this->model_extension_module_aisearch->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aisearch');
			$postedKey = trim(html_entity_decode((string)($post['module_aisearch_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aisearch_api_key'] ?? '');
			$mode = (string)($post['module_aisearch_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';

			$this->model_setting_setting->editSetting('module_aisearch', array(
				'module_aisearch_status'  => (int)!empty($post['module_aisearch_status']),
				'module_aisearch_mode'    => $mode,
				'module_aisearch_api_key' => $apiKey,
				'module_aisearch_limit'   => max(2, min(24, (int)($post['module_aisearch_limit'] ?? 8))),
				'module_aisearch_instant' => (int)!empty($post['module_aisearch_instant']),
				'module_aisearch_banner'  => trim(html_entity_decode((string)($post['module_aisearch_banner'] ?? 'AI Semantic Results'), ENT_QUOTES, 'UTF-8')) ?: 'AI Semantic Results'
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aisearch', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aisearch', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aisearch');
		$defaults = array(
			'module_aisearch_status'  => 0,
			'module_aisearch_mode'    => 'local',
			'module_aisearch_api_key' => '',
			'module_aisearch_limit'   => 8,
			'module_aisearch_instant' => 1,
			'module_aisearch_banner'  => 'AI Semantic Results'
		);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aisearch_api_key']) !== '';
		$data['module_aisearch_api_key'] = '';

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aisearch', $token, true);
		$data['rebuild_url'] = html_entity_decode($this->url->link('extension/module/aisearch/rebuild', $token, true), ENT_QUOTES, 'UTF-8');
		$data['test_url'] = HTTP_CATALOG . 'index.php?route=extension/module/aisearch/query';
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data['summary'] = $this->model_extension_module_aisearch->getSummary();
		$data['logs'] = $this->model_extension_module_aisearch->getRecentLogs(20);
		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/aisearch', $data));
	}

	public function rebuild() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aisearch')) {
			$json['error'] = 'Permission denied.';
		} else {
			$this->load->model('extension/module/aisearch');
			$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
			$key = (string)$this->config->get('module_aisearch_api_key');
			$cnt = $this->model_extension_module_aisearch->rebuildIndex($mode, $key);
			$json['success'] = "Indexed {$cnt} active product(s) cleanly.";
			$json['indexed'] = $cnt;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function onProductSave(&$route, &$args, &$output) {
		$pid = isset($args[0]) && is_numeric($args[0]) ? (int)$args[0] : (int)$output;
		if ($pid <= 0) return;
		$this->load->model('extension/module/aisearch');
		$mode = (string)$this->config->get('module_aisearch_mode') ?: 'local';
		$key = (string)$this->config->get('module_aisearch_api_key');
		$this->model_extension_module_aisearch->indexProduct($pid, $mode, $key);
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aisearch')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aisearch');
		$this->load->model('setting/event');
		$this->model_extension_module_aisearch->ensureTables();
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $ev[0], $ev[1], 1, 2);
		}
		$this->model_extension_module_aisearch->rebuildIndex('local', '');
	}

	public function uninstall() {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}

	private function events() {
		return array(
			'aisearch_header'      => array('catalog/view/common/header/after', 'extension/module/aisearch/injectHeader'),
			'aisearch_search_view' => array('catalog/view/product/search/after', 'extension/module/aisearch/injectSearchResults'),
			'aisearch_prod_add'    => array('admin/model/catalog/product/addProduct/after', 'extension/module/aisearch/onProductSave'),
			'aisearch_prod_edit'   => array('admin/model/catalog/product/editProduct/after', 'extension/module/aisearch/onProductSave')
		);
	}
}

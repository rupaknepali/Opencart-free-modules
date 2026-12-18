<?php
/**
 * Admin Controller for OC3 AIVisualSearch.
 */
class ControllerExtensionModuleAivisualsearch extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aivisualsearch');
		$this->load->model('extension/module/aivisualsearch');
		$this->load->model('setting/setting');
		$this->model_extension_module_aivisualsearch->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aivisualsearch');
			$postedKey = trim(html_entity_decode((string)($post['module_aivisualsearch_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aivisualsearch_api_key'] ?? '');
			$mode = (string)($post['module_aivisualsearch_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aivisualsearch', array(
				'module_aivisualsearch_status'  => (int)!empty($post['module_aivisualsearch_status']),
				'module_aivisualsearch_mode'    => $mode,
				'module_aivisualsearch_api_key' => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aivisualsearch', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aivisualsearch', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aivisualsearch');
		$defaults = array('module_aivisualsearch_status' => 0, 'module_aivisualsearch_mode' => 'local', 'module_aivisualsearch_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aivisualsearch_api_key']) !== '';
		$data['module_aivisualsearch_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aivisualsearch', $token, true);
		$data['index_url'] = html_entity_decode($this->url->link('extension/module/aivisualsearch/reindex', $token, true), ENT_QUOTES, 'UTF-8');
		$data['storefront_url'] = HTTP_CATALOG . 'index.php?route=extension/module/aivisualsearch';
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aivisualsearch->getSummary();
		$data['rows'] = $this->model_extension_module_aivisualsearch->getSampleIndex(20);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aivisualsearch', $data));
	}

	public function reindex() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aivisualsearch')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aivisualsearch');
			$cnt = $this->model_extension_module_aivisualsearch->rebuildVisualIndex();
			$json['success'] = "Indexed {$cnt} active product images (GD dominant RGB + tags).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aivisualsearch')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aivisualsearch');
		$this->load->model('setting/event');
		$this->model_extension_module_aivisualsearch->ensureTables();
		$this->model_setting_event->deleteEventByCode('aivisualsearch_header_btn');
		$this->model_setting_event->addEvent('aivisualsearch_header_btn', 'catalog/view/common/header/after', 'extension/module/aivisualsearch/injectHeaderButton', 1, 2);
		$this->model_extension_module_aivisualsearch->rebuildVisualIndex();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aivisualsearch_header_btn');
	}
}

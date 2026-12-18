<?php
class ControllerExtensionModuleAireviews extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aireviews');
		$this->load->model('extension/module/aireviews');
		$this->load->model('setting/setting');
		$this->model_extension_module_aireviews->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aireviews');
			$postedKey = trim(html_entity_decode((string)($post['module_aireviews_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aireviews_api_key'] ?? '');
			$mode = (string)($post['module_aireviews_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';

			$this->model_setting_setting->editSetting('module_aireviews', array(
				'module_aireviews_status'  => (int)!empty($post['module_aireviews_status']),
				'module_aireviews_mode'    => $mode,
				'module_aireviews_api_key' => $apiKey,
				'module_aireviews_heading' => trim(html_entity_decode((string)($post['module_aireviews_heading'] ?? 'AI Customer Review Summary'), ENT_QUOTES, 'UTF-8'))
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aireviews', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aireviews', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_aireviews');
		$defaults = array('module_aireviews_status' => 0, 'module_aireviews_mode' => 'local', 'module_aireviews_api_key' => '', 'module_aireviews_heading' => 'AI Customer Review Summary');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aireviews_api_key']) !== '';
		$data['module_aireviews_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aireviews', $token, true);
		$data['run_url'] = html_entity_decode($this->url->link('extension/module/aireviews/summarize', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summaries'] = $this->model_extension_module_aireviews->getSummaries();
		$data['audit'] = $this->model_extension_module_aireviews->getSpamAudit(15);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aireviews', $data));
	}

	public function summarize() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aireviews')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aireviews');
			$cnt = $this->model_extension_module_aireviews->summarizeAll((string)$this->config->get('module_aireviews_mode') ?: 'local', (string)$this->config->get('module_aireviews_api_key'));
			$json['success'] = "Summarized reviews for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aireviews')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aireviews');
		$this->load->model('setting/event');
		$this->model_extension_module_aireviews->ensureTables();
		$this->model_setting_event->deleteEventByCode('aireviews_pdp');
		$this->model_setting_event->addEvent('aireviews_pdp', 'catalog/view/product/product/after', 'extension/module/aireviews/injectSummary', 1, 5);
		$this->model_extension_module_aireviews->summarizeAll('local', '');
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aireviews_pdp');
	}
}

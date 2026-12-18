<?php
/**
 * Admin Controller for OC3 AISpec.
 */
class ControllerExtensionModuleAispec extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aispec');
		$this->load->model('extension/module/aispec');
		$this->load->model('setting/setting');
		$this->model_extension_module_aispec->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aispec');
			$postedKey = trim(html_entity_decode((string)($post['module_aispec_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aispec_api_key'] ?? '');
			$mode = (string)($post['module_aispec_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aispec', array(
				'module_aispec_status'  => (int)!empty($post['module_aispec_status']),
				'module_aispec_mode'    => $mode,
				'module_aispec_api_key' => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aispec', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aispec', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aispec');
		$defaults = array('module_aispec_status' => 0, 'module_aispec_mode' => 'local', 'module_aispec_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aispec_api_key']) !== '';
		$data['module_aispec_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aispec', $token, true);
		$data['scan_url'] = html_entity_decode($this->url->link('extension/module/aispec/scan', $token, true), ENT_QUOTES, 'UTF-8');
		$data['apply_url'] = html_entity_decode($this->url->link('extension/module/aispec/apply', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aispec->getSummary();
		$data['rows'] = $this->model_extension_module_aispec->getQueue(25);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aispec', $data));
	}

	public function scan() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aispec')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aispec');
			$cnt = $this->model_extension_module_aispec->scanCatalog();
			$json['success'] = "Scanned catalog descriptions and extracted structured specs for {$cnt} products.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function apply() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aispec')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aispec');
			$cnt = $this->model_extension_module_aispec->applyAllPending();
			$json['success'] = "Written extracted AI attributes into oc_product_attribute for {$cnt} product(s).";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aispec')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aispec');
		$this->model_extension_module_aispec->ensureTables();
		$this->model_extension_module_aispec->scanCatalog();
	}

	public function uninstall() {}
}

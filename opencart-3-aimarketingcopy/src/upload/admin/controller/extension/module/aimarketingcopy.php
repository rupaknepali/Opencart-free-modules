<?php
/**
 * Admin Controller for OC3 AIMarketingCopy.
 */
class ControllerExtensionModuleAimarketingcopy extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aimarketingcopy');
		$this->load->model('extension/module/aimarketingcopy');
		$this->load->model('setting/setting');
		$this->model_extension_module_aimarketingcopy->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aimarketingcopy');
			$postedKey = trim(html_entity_decode((string)($post['module_aimarketingcopy_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aimarketingcopy_api_key'] ?? '');
			$mode = (string)($post['module_aimarketingcopy_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aimarketingcopy', array(
				'module_aimarketingcopy_status'  => (int)!empty($post['module_aimarketingcopy_status']),
				'module_aimarketingcopy_mode'    => $mode,
				'module_aimarketingcopy_api_key' => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aimarketingcopy', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aimarketingcopy', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aimarketingcopy');
		$defaults = array('module_aimarketingcopy_status' => 0, 'module_aimarketingcopy_mode' => 'local', 'module_aimarketingcopy_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aimarketingcopy_api_key']) !== '';
		$data['module_aimarketingcopy_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aimarketingcopy', $token, true);
		$data['generate_url'] = html_entity_decode($this->url->link('extension/module/aimarketingcopy/generate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['products'] = $this->model_extension_module_aimarketingcopy->getActiveProducts(60);
		$data['latest'] = $this->model_extension_module_aimarketingcopy->getLatestDraft();
		$data['drafts'] = $this->model_extension_module_aimarketingcopy->getDrafts(15);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aimarketingcopy', $data));
	}

	public function generate() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimarketingcopy')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aimarketingcopy');
			$pid = (int)($this->request->post['product_id'] ?? 0);
			$tone = (string)($this->request->post['tone'] ?? 'benefit');
			if ($pid <= 0) $json['error'] = 'Select a product first.';
			else {
				$d = $this->model_extension_module_aimarketingcopy->generateKit($pid, $tone);
				$json['success'] = 'Generated Launch Kit #' . (int)($d['draft_id'] ?? 0) . ' for ' . ($d['product_name'] ?? 'product') . '.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aimarketingcopy')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aimarketingcopy');
		$this->model_extension_module_aimarketingcopy->ensureTables();
	}

	public function uninstall() {}
}

<?php
/**
 * Admin Controller for OC3 AICohort.
 */
class ControllerExtensionModuleAicohort extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aicohort');
		$this->load->model('extension/module/aicohort');
		$this->load->model('setting/setting');
		$this->model_extension_module_aicohort->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aicohort');
			$postedKey = trim(html_entity_decode((string)($post['module_aicohort_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aicohort_api_key'] ?? '');
			$mode = (string)($post['module_aicohort_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aicohort', array(
				'module_aicohort_status'  => (int)!empty($post['module_aicohort_status']),
				'module_aicohort_mode'    => $mode,
				'module_aicohort_api_key' => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aicohort', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aicohort', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aicohort');
		$defaults = array('module_aicohort_status' => 0, 'module_aicohort_mode' => 'local', 'module_aicohort_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aicohort_api_key']) !== '';
		$data['module_aicohort_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aicohort', $token, true);
		$data['recompute_url'] = html_entity_decode($this->url->link('extension/module/aicohort/recompute', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['cohorts'] = $this->model_extension_module_aicohort->getCohorts();
		$data['gateways'] = $this->model_extension_module_aicohort->getGateways(12);
		$data['executive_note'] = $data['cohorts'][0]['ai_note'] ?? 'Click Recompute Cohorts to analyze buyer retention.';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aicohort', $data));
	}

	public function recompute() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aicohort')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aicohort');
			$res = $this->model_extension_module_aicohort->recomputeCohorts();
			$json['success'] = "Computed {$res['cohorts']} cohort(s), {$res['buyers']} unique buyers, and {$res['gateways']} gateway SKUs.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aicohort')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aicohort');
		$this->model_extension_module_aicohort->ensureTables();
		$this->model_extension_module_aicohort->recomputeCohorts();
	}

	public function uninstall() {}
}

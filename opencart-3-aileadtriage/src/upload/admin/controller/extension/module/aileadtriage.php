<?php
/**
 * Admin Controller for OC3 AILeadTriage.
 */
class ControllerExtensionModuleAileadtriage extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aileadtriage');
		$this->load->model('extension/module/aileadtriage');
		$this->load->model('setting/setting');
		$this->model_extension_module_aileadtriage->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aileadtriage');
			$postedKey = trim(html_entity_decode((string)($post['module_aileadtriage_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aileadtriage_api_key'] ?? '');
			$mode = (string)($post['module_aileadtriage_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aileadtriage', array(
				'module_aileadtriage_status'  => (int)!empty($post['module_aileadtriage_status']),
				'module_aileadtriage_mode'    => $mode,
				'module_aileadtriage_api_key' => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aileadtriage', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aileadtriage', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aileadtriage');
		$defaults = array('module_aileadtriage_status' => 0, 'module_aileadtriage_mode' => 'local', 'module_aileadtriage_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aileadtriage_api_key']) !== '';
		$data['module_aileadtriage_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aileadtriage', $token, true);
		$data['review_url'] = html_entity_decode($this->url->link('extension/module/aileadtriage/review', $token, true), ENT_QUOTES, 'UTF-8');
		$data['contact_url'] = HTTP_CATALOG . 'index.php?route=information/contact';
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aileadtriage->getSummary();
		$data['leads'] = $this->model_extension_module_aileadtriage->getLeads(25);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aileadtriage', $data));
	}

	public function review() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aileadtriage')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aileadtriage');
			$id = (int)($this->request->post['lead_id'] ?? 0);
			if ($id > 0) $this->model_extension_module_aileadtriage->markReviewed($id);
			$json['success'] = 'Marked lead #' . $id . ' as REVIEWED.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aileadtriage')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aileadtriage');
		$this->load->model('setting/event');
		$this->model_extension_module_aileadtriage->ensureTables();
		$this->model_setting_event->deleteEventByCode('aileadtriage_contact_capture');
		$this->model_setting_event->addEvent('aileadtriage_contact_capture', 'catalog/controller/information/contact/before', 'extension/module/aileadtriage/onContactSubmit', 1, 1);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aileadtriage_contact_capture');
	}
}

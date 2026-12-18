<?php
/**
 * Admin Controller for OC3 AIGuide.
 */
class ControllerExtensionModuleAiguide extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aiguide');
		$this->load->model('extension/module/aiguide');
		$this->load->model('setting/setting');
		$this->model_extension_module_aiguide->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aiguide');
			$postedKey = trim(html_entity_decode((string)($post['module_aiguide_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aiguide_api_key'] ?? '');
			$mode = (string)($post['module_aiguide_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_aiguide', array(
				'module_aiguide_status'   => (int)!empty($post['module_aiguide_status']),
				'module_aiguide_mode'     => $mode,
				'module_aiguide_api_key'  => $apiKey,
				'module_aiguide_show_faq' => (int)!empty($post['module_aiguide_show_faq'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aiguide', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aiguide', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aiguide');
		$defaults = array('module_aiguide_status' => 0, 'module_aiguide_mode' => 'local', 'module_aiguide_api_key' => '', 'module_aiguide_show_faq' => 1);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aiguide_api_key']) !== '';
		$data['module_aiguide_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aiguide', $token, true);
		$data['generate_url'] = html_entity_decode($this->url->link('extension/module/aiguide/generate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['guides'] = $this->model_extension_module_aiguide->getGuides();
		$data['catalog_url'] = HTTP_CATALOG;

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aiguide', $data));
	}

	public function generate() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aiguide')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aiguide');
			$cnt = $this->model_extension_module_aiguide->generateAllGuides();
			$json['success'] = "Generated/updated buying guides for {$cnt} active categories.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aiguide')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aiguide');
		$this->load->model('setting/event');
		$this->model_extension_module_aiguide->ensureTables();
		$this->model_setting_event->deleteEventByCode('aiguide_category_inject');
		$this->model_setting_event->addEvent('aiguide_category_inject', 'catalog/view/product/category/after', 'extension/module/aiguide/injectCategoryGuide', 1, 2);
		$this->model_extension_module_aiguide->generateAllGuides();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiguide_category_inject');
	}
}

<?php
/**
 * Admin Controller for OC3 AIFinder.
 */
class ControllerExtensionModuleAifinder extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aifinder');
		$this->load->model('extension/module/aifinder');
		$this->load->model('setting/setting');
		$this->model_extension_module_aifinder->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$defaultHeadline = 'Not sure what fits best? Take our 15-second AI Product Finder Quiz';
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aifinder');
			$postedKey = trim(html_entity_decode((string)($post['module_aifinder_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aifinder_api_key'] ?? '');
			$mode = (string)($post['module_aifinder_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$headline = trim(html_entity_decode((string)($post['module_aifinder_headline'] ?? $defaultHeadline), ENT_QUOTES, 'UTF-8'));
			$this->model_setting_setting->editSetting('module_aifinder', array(
				'module_aifinder_status'   => (int)!empty($post['module_aifinder_status']),
				'module_aifinder_headline' => $headline ?: $defaultHeadline,
				'module_aifinder_mode'     => $mode,
				'module_aifinder_api_key'  => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aifinder', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aifinder', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aifinder');
		$defaults = array('module_aifinder_status' => 0, 'module_aifinder_headline' => $defaultHeadline, 'module_aifinder_mode' => 'local', 'module_aifinder_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aifinder_api_key']) !== '';
		$data['module_aifinder_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aifinder', $token, true);
		$data['storefront_url'] = HTTP_CATALOG . 'index.php?route=extension/module/aifinder';
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aifinder->getSummary();
		$data['logs'] = $this->model_extension_module_aifinder->getLogs(20);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aifinder', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aifinder')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aifinder');
		$this->load->model('setting/event');
		$this->model_extension_module_aifinder->ensureTables();
		$this->model_setting_event->deleteEventByCode('aifinder_home_banner');
		$this->model_setting_event->addEvent('aifinder_home_banner', 'catalog/view/common/home/after', 'extension/module/aifinder/injectBanner', 1, 2);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aifinder_home_banner');
	}
}

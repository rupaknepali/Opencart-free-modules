<?php
/**
 * Admin Controller for OC3 AINegotiator.
 */
class ControllerExtensionModuleAinegotiator extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/ainegotiator');
		$this->load->model('extension/module/ainegotiator');
		$this->load->model('setting/setting');
		$this->model_extension_module_ainegotiator->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_ainegotiator');
			$postedKey = trim(html_entity_decode((string)($post['module_ainegotiator_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_ainegotiator_api_key'] ?? '');
			$mode = (string)($post['module_ainegotiator_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';
			$this->model_setting_setting->editSetting('module_ainegotiator', array(
				'module_ainegotiator_status'    => (int)!empty($post['module_ainegotiator_status']),
				'module_ainegotiator_max_disc'  => max(1, min(60, (int)($post['module_ainegotiator_max_disc'] ?? 15))),
				'module_ainegotiator_min_price' => max(0, (float)($post['module_ainegotiator_min_price'] ?? 50)),
				'module_ainegotiator_valid_hrs' => max(1, min(720, (int)($post['module_ainegotiator_valid_hrs'] ?? 48))),
				'module_ainegotiator_mode'      => $mode,
				'module_ainegotiator_api_key'   => $apiKey
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/ainegotiator', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/ainegotiator', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_ainegotiator');
		$defaults = array('module_ainegotiator_status' => 0, 'module_ainegotiator_max_disc' => 15, 'module_ainegotiator_min_price' => 50, 'module_ainegotiator_valid_hrs' => 48, 'module_ainegotiator_mode' => 'local', 'module_ainegotiator_api_key' => '');
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_ainegotiator_api_key']) !== '';
		$data['module_ainegotiator_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/ainegotiator', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_ainegotiator->getSummary();
		$data['offers'] = $this->model_extension_module_ainegotiator->getOffers(25);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/ainegotiator', $data));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/ainegotiator')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/ainegotiator');
		$this->load->model('setting/event');
		$this->model_extension_module_ainegotiator->ensureTables();
		$this->model_setting_event->deleteEventByCode('ainegotiator_pdp_box');
		$this->model_setting_event->addEvent('ainegotiator_pdp_box', 'catalog/view/product/product/after', 'extension/module/ainegotiator/injectProductWidget', 1, 2);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('ainegotiator_pdp_box');
	}
}

<?php
class ControllerExtensionModuleAitranslate extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aitranslate');
		$this->load->model('extension/module/aitranslate');
		$this->load->model('setting/setting');
		$this->model_extension_module_aitranslate->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$existing = $this->model_setting_setting->getSetting('module_aitranslate');
			$postedKey = trim(html_entity_decode((string)($post['module_aitranslate_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aitranslate_api_key'] ?? '');
			$mode = (string)($post['module_aitranslate_mode'] ?? 'local');
			if (!in_array($mode, array('local', 'openai', 'gemini'), true)) $mode = 'local';

			$this->model_setting_setting->editSetting('module_aitranslate', array(
				'module_aitranslate_status'         => (int)!empty($post['module_aitranslate_status']),
				'module_aitranslate_mode'           => $mode,
				'module_aitranslate_api_key'        => $apiKey,
				'module_aitranslate_default_target' => preg_replace('/[^a-zA-Z0-9_-]/', '', (string)($post['module_aitranslate_default_target'] ?? 'es-es')) ?: 'es-es',
				'module_aitranslate_auto_on_save'   => (int)!empty($post['module_aitranslate_auto_on_save'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aitranslate', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aitranslate', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_aitranslate');
		$defaults = array('module_aitranslate_status' => 0, 'module_aitranslate_mode' => 'local', 'module_aitranslate_api_key' => '', 'module_aitranslate_default_target' => 'es-es', 'module_aitranslate_auto_on_save' => 0);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['has_api_key'] = trim((string)$data['module_aitranslate_api_key']) !== '';
		$data['module_aitranslate_api_key'] = '';
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aitranslate', $token, true);
		$data['run_one_url'] = html_entity_decode($this->url->link('extension/module/aitranslate/runOne', $token, true), ENT_QUOTES, 'UTF-8');
		$data['run_batch_url'] = html_entity_decode($this->url->link('extension/module/aitranslate/runBatch', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['languages'] = $this->model_extension_module_aitranslate->getLanguages();
		$data['products'] = $this->model_extension_module_aitranslate->getProductsList();
		$data['logs'] = $this->model_extension_module_aitranslate->getLogs(20);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aitranslate', $data));
	}

	public function runOne() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aitranslate')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aitranslate');
			$target = trim((string)($this->request->post['target_lang'] ?? 'es-es'));
			$res = $this->model_extension_module_aitranslate->translateProduct((int)($this->request->post['product_id'] ?? 0), $target, (string)$this->config->get('module_aitranslate_mode') ?: 'local', (string)$this->config->get('module_aitranslate_api_key'));
			if (!empty($res['error'])) $json['error'] = $res['error'];
			else $json['success'] = "Translated '{$res['name']}' into {$target} (" . ($res['written'] ? 'saved to DB' : 'preview logged') . ').';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function runBatch() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aitranslate')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aitranslate');
			$target = trim((string)($this->request->post['target_lang'] ?? 'es-es'));
			$cnt = $this->model_extension_module_aitranslate->batchTranslateMissing($target, (string)$this->config->get('module_aitranslate_mode') ?: 'local', (string)$this->config->get('module_aitranslate_api_key'), 10);
			$json['success'] = "Translated {$cnt} product(s) toward '{$target}'.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function onProductSave(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aitranslate_status') || !(int)$this->config->get('module_aitranslate_auto_on_save')) return;
		$pid = isset($args[0]) && is_numeric($args[0]) ? (int)$args[0] : (int)$output;
		if ($pid <= 0) return;
		$this->load->model('extension/module/aitranslate');
		$this->model_extension_module_aitranslate->translateProduct($pid, (string)$this->config->get('module_aitranslate_default_target') ?: 'es-es', (string)$this->config->get('module_aitranslate_mode') ?: 'local', (string)$this->config->get('module_aitranslate_api_key'));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aitranslate')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aitranslate');
		$this->load->model('setting/event');
		$this->model_extension_module_aitranslate->ensureTables();
		foreach ($this->events() as $code => $ev) { $this->model_setting_event->deleteEventByCode($code); $this->model_setting_event->addEvent($code, $ev[0], $ev[1], 1, 6); }
	}

	public function uninstall() {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}

	private function events() {
		return array(
			'aitranslate_add'  => array('admin/model/catalog/product/addProduct/after', 'extension/module/aitranslate/onProductSave'),
			'aitranslate_edit' => array('admin/model/catalog/product/editProduct/after', 'extension/module/aitranslate/onProductSave')
		);
	}
}

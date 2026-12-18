<?php
class ControllerExtensionModuleAipricing extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aipricing');
		$this->load->model('extension/module/aipricing');
		$this->load->model('setting/setting');
		$this->model_extension_module_aipricing->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_aipricing', array(
				'module_aipricing_status'            => (int)!empty($post['module_aipricing_status']),
				'module_aipricing_min_margin_pct'    => max(1, min(90, (int)($post['module_aipricing_min_margin_pct'] ?? 20))),
				'module_aipricing_max_up_pct'        => max(1, min(50, (int)($post['module_aipricing_max_up_pct'] ?? 8))),
				'module_aipricing_max_down_pct'      => max(1, min(50, (int)($post['module_aipricing_max_down_pct'] ?? 10))),
				'module_aipricing_fallback_cost_pct' => max(10, min(95, (int)($post['module_aipricing_fallback_cost_pct'] ?? 60))),
				'module_aipricing_show_badge'        => (int)!empty($post['module_aipricing_show_badge'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aipricing', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aipricing', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_aipricing');
		$defaults = array('module_aipricing_status' => 0, 'module_aipricing_min_margin_pct' => 20, 'module_aipricing_max_up_pct' => 8, 'module_aipricing_max_down_pct' => 10, 'module_aipricing_fallback_cost_pct' => 60, 'module_aipricing_show_badge' => 1);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aipricing', $token, true);
		$data['gen_url'] = html_entity_decode($this->url->link('extension/module/aipricing/generate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['apply_url'] = html_entity_decode($this->url->link('extension/module/aipricing/apply', $token, true), ENT_QUOTES, 'UTF-8');
		$data['rollback_url'] = html_entity_decode($this->url->link('extension/module/aipricing/rollback', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['proposals'] = $this->model_extension_module_aipricing->getProposals(40);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aipricing', $data));
	}

	public function generate() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aipricing')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aipricing');
			$res = $this->model_extension_module_aipricing->generateProposals((float)($this->config->get('module_aipricing_min_margin_pct') ?: 20), (float)($this->config->get('module_aipricing_max_up_pct') ?: 8), (float)($this->config->get('module_aipricing_max_down_pct') ?: 10), (float)($this->config->get('module_aipricing_fallback_cost_pct') ?: 60));
			$sync = $res['dropship_synced'] ? ' (DropshipPO wholesale costs synced)' : '';
			$json['success'] = "Analyzed {$res['total']} products; {$res['changes']} bounded price change(s) proposed{$sync}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function apply() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aipricing')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aipricing'); $cnt = $this->model_extension_module_aipricing->applyProposals(); $json['success'] = "Applied {$cnt} approved price change(s)."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function rollback() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aipricing')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aipricing'); $cnt = $this->model_extension_module_aipricing->rollbackLast(); $json['success'] = "Rolled back {$cnt} live product price(s)."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aipricing')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aipricing');
		$this->load->model('setting/event');
		$this->model_extension_module_aipricing->ensureTables();
		$this->model_setting_event->deleteEventByCode('aipricing_pdp');
		$this->model_setting_event->addEvent('aipricing_pdp', 'catalog/view/product/product/after', 'extension/module/aipricing/injectBadge', 1, 6);
		$this->model_extension_module_aipricing->generateProposals();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aipricing_pdp');
	}
}

<?php
class ControllerExtensionModuleAirfm extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/airfm');
		$this->load->model('extension/module/airfm');
		$this->load->model('setting/setting');
		$this->model_extension_module_airfm->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_airfm', array(
				'module_airfm_status'       => (int)!empty($post['module_airfm_status']),
				'module_airfm_risk_days'    => max(7, min(365, (int)($post['module_airfm_risk_days'] ?? 45))),
				'module_airfm_coupon_pct'   => max(1, min(80, (int)($post['module_airfm_coupon_pct'] ?? 15))),
				'module_airfm_wallet_bonus' => max(0, (float)($post['module_airfm_wallet_bonus'] ?? 10)),
				'module_airfm_show_account' => (int)!empty($post['module_airfm_show_account'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/airfm', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/airfm', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_airfm');
		$defaults = array('module_airfm_status' => 0, 'module_airfm_risk_days' => 45, 'module_airfm_coupon_pct' => 15, 'module_airfm_wallet_bonus' => 10, 'module_airfm_show_account' => 1);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/airfm', $token, true);
		$data['score_url'] = html_entity_decode($this->url->link('extension/module/airfm/compute', $token, true), ENT_QUOTES, 'UTF-8');
		$data['winback_url'] = html_entity_decode($this->url->link('extension/module/airfm/winback', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_airfm->getSummary();
		$data['segments'] = $this->model_extension_module_airfm->getSegments(40);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/airfm', $data));
	}

	public function compute() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/airfm')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/airfm'); $cnt = $this->model_extension_module_airfm->scoreCustomers(max(7, (int)($this->config->get('module_airfm_risk_days') ?: 45))); $json['success'] = "Scored {$cnt} active customer(s) across RFM & churn tiers."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function winback() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/airfm')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/airfm');
			$res = $this->model_extension_module_airfm->issueWinBack((int)($this->request->post['customer_id'] ?? 0), max(1, (int)($this->config->get('module_airfm_coupon_pct') ?: 15)), max(0.0, (float)($this->config->get('module_airfm_wallet_bonus') ?? 10)));
			if (!empty($res['error'])) $json['error'] = $res['error']; else $json['success'] = $res['message'];
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/airfm')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/airfm');
		$this->load->model('setting/event');
		$this->model_extension_module_airfm->ensureTables();
		$this->model_setting_event->deleteEventByCode('airfm_account');
		$this->model_setting_event->addEvent('airfm_account', 'catalog/view/account/account/after', 'extension/module/airfm/injectAccountTier', 1, 5);
		$this->model_extension_module_airfm->scoreCustomers();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('airfm_account');
	}
}

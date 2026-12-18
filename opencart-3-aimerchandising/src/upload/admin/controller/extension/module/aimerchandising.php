<?php
class ControllerExtensionModuleAimerchandising extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aimerchandising');
		$this->load->model('extension/module/aimerchandising');
		$this->load->model('setting/setting');
		$this->model_extension_module_aimerchandising->seedDefaultRuleIfEmpty();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_aimerchandising', array(
				'module_aimerchandising_status'          => (int)!empty($post['module_aimerchandising_status']),
				'module_aimerchandising_default_cost_pct'=> max(10, min(95, (int)($post['module_aimerchandising_default_cost_pct'] ?? 60))),
				'module_aimerchandising_w_vel'           => max(0, min(100, (int)($post['module_aimerchandising_w_vel'] ?? 35))),
				'module_aimerchandising_w_conv'          => max(0, min(100, (int)($post['module_aimerchandising_w_conv'] ?? 25))),
				'module_aimerchandising_w_margin'        => max(0, min(100, (int)($post['module_aimerchandising_w_margin'] ?? 25))),
				'module_aimerchandising_w_stock'         => max(0, min(100, (int)($post['module_aimerchandising_w_stock'] ?? 15))),
				'module_aimerchandising_show_badges'     => (int)!empty($post['module_aimerchandising_show_badges'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aimerchandising', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aimerchandising', $token, true))
		);

		$saved = $this->model_setting_setting->getSetting('module_aimerchandising');
		$defaults = array(
			'module_aimerchandising_status' => 0, 'module_aimerchandising_default_cost_pct' => 60,
			'module_aimerchandising_w_vel' => 35, 'module_aimerchandising_w_conv' => 25,
			'module_aimerchandising_w_margin' => 25, 'module_aimerchandising_w_stock' => 15,
			'module_aimerchandising_show_badges' => 1
		);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aimerchandising', $token, true);
		$data['score_url'] = html_entity_decode($this->url->link('extension/module/aimerchandising/runScore', $token, true), ENT_QUOTES, 'UTF-8');
		$data['apply_url'] = html_entity_decode($this->url->link('extension/module/aimerchandising/applySort', $token, true), ENT_QUOTES, 'UTF-8');
		$data['restore_url'] = html_entity_decode($this->url->link('extension/module/aimerchandising/restoreSort', $token, true), ENT_QUOTES, 'UTF-8');
		$data['add_rule_url'] = html_entity_decode($this->url->link('extension/module/aimerchandising/addRule', $token, true), ENT_QUOTES, 'UTF-8');
		$data['del_rule_url'] = html_entity_decode($this->url->link('extension/module/aimerchandising/deleteRule', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$this->load->model('catalog/category');
		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name'));
		$data['rules'] = $this->model_extension_module_aimerchandising->getRules();
		$data['scores'] = $this->model_extension_module_aimerchandising->getScoreboard(40);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/aimerchandising', $data));
	}

	public function runScore() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aimerchandising');
			$res = $this->model_extension_module_aimerchandising->scoreCatalog(array(
				'vel' => ((int)($this->config->get('module_aimerchandising_w_vel') ?: 35)) / 100.0,
				'conv' => ((int)($this->config->get('module_aimerchandising_w_conv') ?: 25)) / 100.0,
				'margin' => ((int)($this->config->get('module_aimerchandising_w_margin') ?: 25)) / 100.0,
				'stock' => ((int)($this->config->get('module_aimerchandising_w_stock') ?: 15)) / 100.0,
				'default_cost_pct' => (int)($this->config->get('module_aimerchandising_default_cost_pct') ?: 60)
			));
			$extra = $res['dropship_linked'] ? ' (DropshipPO wholesale costs synced)' : '';
			$json['success'] = "Scored {$res['count']} active product(s){$extra}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function applySort() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aimerchandising'); $cnt = $this->model_extension_module_aimerchandising->applySortOrders(); $json['success'] = "Updated catalog sort_order for {$cnt} product(s)."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function restoreSort() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aimerchandising'); $cnt = $this->model_extension_module_aimerchandising->restoreSortOrders(); $json['success'] = "Restored original sort_order for {$cnt} product(s)."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addRule() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $json['error'] = 'Permission denied.';
		else {
			$name = trim(html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($name === '') $json['error'] = 'Rule name is required.';
			else {
				$this->load->model('extension/module/aimerchandising');
				$this->model_extension_module_aimerchandising->addRule($name, (int)($this->request->post['category_id'] ?? 0), trim(html_entity_decode((string)($this->request->post['keyword'] ?? ''), ENT_QUOTES, 'UTF-8')), (float)($this->request->post['min_margin_pct'] ?? 0), (int)($this->request->post['min_stock'] ?? 1), trim(html_entity_decode((string)($this->request->post['badge_text'] ?? ''), ENT_QUOTES, 'UTF-8')), (int)!empty($this->request->post['pin_top']));
				$json['success'] = 'Merchandising rule added.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRule() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aimerchandising'); $this->model_extension_module_aimerchandising->deleteRule((int)($this->request->post['rule_id'] ?? 0)); $json['success'] = 'Rule deleted.'; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aimerchandising')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aimerchandising');
		$this->load->model('setting/event');
		$this->model_extension_module_aimerchandising->seedDefaultRuleIfEmpty();
		foreach ($this->events() as $code => $ev) { $this->model_setting_event->deleteEventByCode($code); $this->model_setting_event->addEvent($code, $ev[0], $ev[1], 1, 3); }
		$this->model_extension_module_aimerchandising->scoreCatalog();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}

	private function events() {
		return array(
			'aimerchandising_pdp' => array('catalog/view/product/product/after', 'extension/module/aimerchandising/injectProductBadge'),
			'aimerchandising_cat' => array('catalog/view/product/category/after', 'extension/module/aimerchandising/injectCategoryHighlights')
		);
	}
}

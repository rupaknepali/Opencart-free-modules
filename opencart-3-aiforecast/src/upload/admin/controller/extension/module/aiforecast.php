<?php
class ControllerExtensionModuleAiforecast extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aiforecast');
		$this->load->model('extension/module/aiforecast');
		$this->load->model('setting/setting');
		$this->model_extension_module_aiforecast->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_aiforecast', array(
				'module_aiforecast_status'         => (int)!empty($post['module_aiforecast_status']),
				'module_aiforecast_lead_days'      => max(1, min(90, (int)($post['module_aiforecast_lead_days'] ?? 7))),
				'module_aiforecast_cover_days'     => max(7, min(180, (int)($post['module_aiforecast_cover_days'] ?? 30))),
				'module_aiforecast_safety_days'    => max(0, min(60, (int)($post['module_aiforecast_safety_days'] ?? 7))),
				'module_aiforecast_scarcity_badge' => (int)!empty($post['module_aiforecast_scarcity_badge'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aiforecast', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aiforecast', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_aiforecast');
		$defaults = array('module_aiforecast_status' => 0, 'module_aiforecast_lead_days' => 7, 'module_aiforecast_cover_days' => 30, 'module_aiforecast_safety_days' => 7, 'module_aiforecast_scarcity_badge' => 1);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aiforecast', $token, true);
		$data['run_url'] = html_entity_decode($this->url->link('extension/module/aiforecast/compute', $token, true), ENT_QUOTES, 'UTF-8');
		$data['csv_url'] = html_entity_decode($this->url->link('extension/module/aiforecast/exportCsv', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aiforecast->getSummary();
		$data['rows'] = $this->model_extension_module_aiforecast->getRows(50);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aiforecast', $data));
	}

	public function compute() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aiforecast')) $json['error'] = 'Permission denied.';
		else {
			$this->load->model('extension/module/aiforecast');
			$res = $this->model_extension_module_aiforecast->runForecast(max(1, (int)($this->config->get('module_aiforecast_lead_days') ?: 7)), max(7, (int)($this->config->get('module_aiforecast_cover_days') ?: 30)), max(0, (int)($this->config->get('module_aiforecast_safety_days') ?: 7)));
			$sync = $res['dropship_synced'] ? ' (DropshipPO lead times synced)' : '';
			$json['success'] = "Forecasted {$res['count']} products; {$res['at_risk']} need reorder attention{$sync}.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function exportCsv() {
		if (!$this->user->hasPermission('access', 'extension/module/aiforecast')) return;
		$this->load->model('extension/module/aiforecast');
		$rows = $this->model_extension_module_aiforecast->getRows(500);
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="aiforecast-reorder-' . date('Y-m-d') . '.csv"');
		$out = fopen('php://output', 'w');
		fputcsv($out, array('Product ID', 'Name', 'Model', 'Stock', 'Sold 30d', 'Sold 90d', 'Daily Rate', 'Lead Days', 'Days Left', 'Reorder Qty', 'Status', 'AI Note'));
		foreach ($rows as $r) fputcsv($out, array($r['product_id'], html_entity_decode((string)$r['name'], ENT_QUOTES, 'UTF-8'), $r['model'], $r['stock_qty'], $r['sold_30d'], $r['sold_90d'], $r['daily_rate'], $r['lead_days'], $r['days_left'], $r['reorder_qty'], $r['risk_status'], $r['ai_note']));
		fclose($out);
		exit;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aiforecast')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aiforecast');
		$this->load->model('setting/event');
		$this->model_extension_module_aiforecast->ensureTables();
		$this->model_setting_event->deleteEventByCode('aiforecast_pdp');
		$this->model_setting_event->addEvent('aiforecast_pdp', 'catalog/view/product/product/after', 'extension/module/aiforecast/injectProductUrgency', 1, 4);
		$this->model_extension_module_aiforecast->runForecast();
	}

	public function uninstall() {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiforecast_pdp');
	}
}

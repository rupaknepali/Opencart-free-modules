<?php
class ControllerExtensionModuleAifraud extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/aifraud');
		$this->load->model('extension/module/aifraud');
		$this->load->model('setting/setting');
		$this->model_extension_module_aifraud->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_aifraud', array(
				'module_aifraud_status'      => (int)!empty($post['module_aifraud_status']),
				'module_aifraud_high_thresh' => max(20, min(95, (int)($post['module_aifraud_high_thresh'] ?? 65))),
				'module_aifraud_show_order'  => (int)!empty($post['module_aifraud_show_order'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('extension/module/aifraud', 'user_token=' . $this->session->data['user_token'], true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/aifraud', $token, true))
		);
		$saved = $this->model_setting_setting->getSetting('module_aifraud');
		$defaults = array('module_aifraud_status' => 0, 'module_aifraud_high_thresh' => 65, 'module_aifraud_show_order' => 1);
		foreach ($defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? ''; unset($this->session->data['success']);

		$data['action'] = $this->url->link('extension/module/aifraud', $token, true);
		$data['scan_url'] = html_entity_decode($this->url->link('extension/module/aifraud/scan', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['summary'] = $this->model_extension_module_aifraud->getSummary();
		$data['scores'] = $this->model_extension_module_aifraud->getScores(30);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view('extension/module/aifraud', $data));
	}

	public function scan() {
		$json = array();
		if (!$this->user->hasPermission('modify', 'extension/module/aifraud')) $json['error'] = 'Permission denied.';
		else { $this->load->model('extension/module/aifraud'); $res = $this->model_extension_module_aifraud->scanRecentOrders(40); $json['success'] = "Scanned {$res['scanned']} recent order(s); {$res['high']} flagged HIGH risk."; }
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(&$route, &$args, &$output) {
		if (!(int)$this->config->get('module_aifraud_status') || !(int)$this->config->get('module_aifraud_show_order')) return;
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$this->load->model('extension/module/aifraud');
		$this->model_extension_module_aifraud->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aifraud_score` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) { $this->model_extension_module_aifraud->scoreOrder($orderId); $row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aifraud_score` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row; }
		if (!$row) return;
		$lvl = (string)$row['risk_level'];
		$cls = $lvl === 'HIGH' ? 'panel-danger' : ($lvl === 'MEDIUM' ? 'panel-warning' : 'panel-success');
		$card = '<div class="panel ' . $cls . '"><div class="panel-heading"><strong><i class="fa fa-shield"></i> AI Fraud &amp; Risk Score: ' . (int)$row['risk_score'] . '/100 (' . htmlspecialchars($lvl, ENT_QUOTES, 'UTF-8') . ')</strong></div><div class="panel-body"><div><strong>Signals:</strong> ' . htmlspecialchars((string)$row['signals_text'], ENT_QUOTES, 'UTF-8') . '</div><div class="small text-muted">' . htmlspecialchars((string)$row['ai_note'], ENT_QUOTES, 'UTF-8') . '</div></div></div>';
		$pos = strpos($output, '<div class="panel panel-default">');
		if ($pos !== false) $output = substr_replace($output, $card, $pos, 0);
		else $output .= $card;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/aifraud')) $this->error['warning'] = $this->language->get('error_permission');
		return !$this->error;
	}

	public function install() {
		$this->load->model('extension/module/aifraud');
		$this->load->model('setting/event');
		$this->model_extension_module_aifraud->ensureTables();
		foreach ($this->events() as $code => $ev) { $this->model_setting_event->deleteEventByCode($code); $this->model_setting_event->addEvent($code, $ev[0], $ev[1], 1, 2); }
		$this->model_extension_module_aifraud->scanRecentOrders(40);
	}

	public function uninstall() {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}

	private function events() {
		return array(
			'aifraud_order_score' => array('catalog/model/checkout/order/addOrderHistory/after', 'extension/module/aifraud/onOrderSave'),
			'aifraud_admin_view'  => array('admin/view/sale/order_info/after', 'extension/module/aifraud/adminOrderView')
		);
	}
}

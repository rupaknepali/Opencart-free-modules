<?php
namespace Opencart\Admin\Controller\Extension\Aifraud\Module;
/**
 * Admin Controller for AIFraud: order anomaly scanning, high-risk alert thresholds & Admin Order View card injection.
 */
class Aifraud extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aifraud/module/aifraud';

	private array $defaults = [
		'module_aifraud_status'        => 0,
		'module_aifraud_high_thresh'   => 65,
		'module_aifraud_show_order'    => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aifraud_module_aifraud;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['scan_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.scan', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aifraud');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['summary'] = $this->model()->getSummary();
		$data['scores'] = $this->model()->getScores(30);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_aifraud', [
				'module_aifraud_status'      => (int)!empty($post['module_aifraud_status']),
				'module_aifraud_high_thresh' => max(20, min(95, (int)($post['module_aifraud_high_thresh'] ?? 65))),
				'module_aifraud_show_order'  => (int)!empty($post['module_aifraud_show_order'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function scan(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$res = $this->model()->scanRecentOrders(40);
			$json['success'] = "Scanned {$res['scanned']} recent order(s); {$res['high']} flagged HIGH risk.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(string &$route, array &$args, mixed &$output): void {
		if (!(int)$this->config->get('module_aifraud_status') || !(int)$this->config->get('module_aifraud_show_order')) {
			return;
		}
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->model()->ensureTables();
		$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aifraud_score` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		if (!$row) {
			$this->model()->scoreOrder($orderId);
			$row = $this->db->query("SELECT * FROM `" . DB_PREFIX . "aifraud_score` WHERE `order_id` = '" . $orderId . "' LIMIT 1")->row;
		}
		if (!$row) {
			return;
		}
		$lvl = (string)$row['risk_level'];
		$cls = $lvl === 'HIGH' ? 'border-danger' : ($lvl === 'MEDIUM' ? 'border-warning' : 'border-success');
		$bg = $lvl === 'HIGH' ? 'bg-danger text-white' : ($lvl === 'MEDIUM' ? 'bg-warning text-dark' : 'bg-success text-white');
		$card = '<div class="card mb-3 ' . $cls . '"><div class="card-header ' . $bg . '"><i class="fa-solid fa-shield-halved me-2"></i><strong>AI Fraud &amp; Risk Score: ' . (int)$row['risk_score'] . '/100 (' . htmlspecialchars($lvl, ENT_QUOTES, 'UTF-8') . ')</strong></div>'
			. '<div class="card-body"><div><strong>Signals:</strong> ' . htmlspecialchars((string)$row['signals_text'], ENT_QUOTES, 'UTF-8') . '</div>'
			. '<div class="small text-muted mt-1">' . htmlspecialchars((string)$row['ai_note'], ENT_QUOTES, 'UTF-8') . '</div></div></div>';

		$pos = strpos($output, '<div class="card mb-3">');
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos, 0);
		} else {
			$output .= $card;
		}
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $ev) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'AIFraud order anomaly scorer & admin card',
				'trigger'     => $ev[0],
				'action'      => $ev[1],
				'status'      => 1,
				'sort_order'  => 2
			]);
		}
		$this->model()->scanRecentOrders(40);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}

	private function events(): array {
		return [
			'aifraud_order_score' => ['catalog/model/checkout/order.addHistory/after', 'extension/aifraud/module/aifraud.onOrderSave'],
			'aifraud_admin_view'  => ['admin/view/sale/order_info/after', 'extension/aifraud/module/aifraud.adminOrderView']
		];
	}
}

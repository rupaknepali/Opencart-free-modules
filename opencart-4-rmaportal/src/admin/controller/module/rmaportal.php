<?php
namespace Opencart\Admin\Controller\Extension\Rmaportal\Module;
/**
 * RMAPortal: settings + Admin RMA queue with status workflow, return notes, and proof photo inspection.
 */
class Rmaportal extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/rmaportal/module/rmaportal';

	private array $defaults = [
		'module_rmaportal_status'       => 0,
		'module_rmaportal_window_days'  => 30,
		'module_rmaportal_allow_photo'  => 1,
		'module_rmaportal_instructions' => 'Please pack items cleanly with your RMA number written on the shipping label.'
	];

	private function model(): object {
		$this->load->model($this->route);
		return $this->model_extension_rmaportal_module_rmaportal;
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
		$data['update_rma'] = html_entity_decode($this->url->link($this->route . '.updateRma', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_rmaportal');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$data['statuses'] = ['Pending Review', 'Approved - Ship Item', 'Item Received', 'Refunded', 'Rejected'];
		$data['requests'] = [];
		foreach ($this->model()->getRequests() as $row) {
			$data['requests'][] = [
				'rma_id'         => (int)$row['rma_id'],
				'rma_code'       => $row['rma_code'],
				'order_id'       => (int)$row['order_id'],
				'order_href'     => $this->url->link('sale/order.info', $token . '&order_id=' . (int)$row['order_id']),
				'customer_name'  => $row['customer_name'],
				'email'          => $row['email'],
				'product_name'   => $row['product_name'],
				'quantity'       => (int)$row['quantity'],
				'reason'         => $row['reason'],
				'condition_type' => $row['condition_type'],
				'resolution'     => $row['resolution'],
				'photo_url'      => $row['photo'] ? HTTP_CATALOG . 'image/' . ltrim($row['photo'], '/') : '',
				'customer_note'  => $row['customer_note'],
				'admin_note'     => $row['admin_note'],
				'status'         => $row['status'],
				'date_added'     => $row['date_added']
			];
		}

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
			$this->model_setting_setting->editSetting('module_rmaportal', [
				'module_rmaportal_status'       => (int)!empty($post['module_rmaportal_status']),
				'module_rmaportal_window_days'  => max(1, min(365, (int)($post['module_rmaportal_window_days'] ?? 30))),
				'module_rmaportal_allow_photo'  => (int)!empty($post['module_rmaportal_allow_photo']),
				'module_rmaportal_instructions' => trim(html_entity_decode((string)($post['module_rmaportal_instructions'] ?? ''), ENT_QUOTES, 'UTF-8'))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function updateRma(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$rma_id = (int)($this->request->post['rma_id'] ?? 0);
			$status = trim(html_entity_decode((string)($this->request->post['status'] ?? 'Pending Review'), ENT_QUOTES, 'UTF-8'));
			$admin_note = trim(html_entity_decode((string)($this->request->post['admin_note'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$this->model()->updateRequest($rma_id, $status, $admin_note);
			$json['success'] = $this->language->get('text_rma_updated');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			'rmaportal_account'    => ['catalog/view/account/account/after', 'extension/rmaportal/account/rma.accountLink'],
			'rmaportal_order_info' => ['catalog/view/account/order_info/after', 'extension/rmaportal/account/rma.orderButton']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'RMAPortal Account & Order Integration',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_rmaportal', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

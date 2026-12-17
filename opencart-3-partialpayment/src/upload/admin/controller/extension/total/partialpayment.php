<?php
class ControllerExtensionTotalPartialpayment extends Controller {
	private $route = 'extension/total/partialpayment';

	private $defaults = array(
		'total_partialpayment_status'          => 0,
		'total_partialpayment_sort_order'      => 8,
		'total_partialpayment_mode'            => 'optional',
		'total_partialpayment_deposit_type'    => 'P',
		'total_partialpayment_deposit_value'   => 30,
		'total_partialpayment_min_total'       => 100,
		'total_partialpayment_customer_groups' => array()
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_total_partialpayment;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$dtype = ($post['total_partialpayment_deposit_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$dval = max(0.01, (float)($post['total_partialpayment_deposit_value'] ?? 30));
			if ($dtype === 'P' && $dval >= 100) {
				$data['error_warning'] = $this->language->get('error_percent');
			} else {
				$this->model_setting_setting->editSetting('total_partialpayment', array(
					'total_partialpayment_status'          => (int)!empty($post['total_partialpayment_status']),
					'total_partialpayment_sort_order'      => (int)($post['total_partialpayment_sort_order'] ?? 8),
					'total_partialpayment_mode'            => ($post['total_partialpayment_mode'] ?? 'optional') === 'mandatory' ? 'mandatory' : 'optional',
					'total_partialpayment_deposit_type'    => $dtype,
					'total_partialpayment_deposit_value'   => $dval,
					'total_partialpayment_min_total'       => max(0, (float)($post['total_partialpayment_min_total'] ?? 0)),
					'total_partialpayment_customer_groups' => array_values(array_unique(array_map('intval', (array)($post['total_partialpayment_customer_groups'] ?? array()))))
				));
				$this->session->data['success'] = $this->language->get('text_success');
				$this->response->redirect($this->url->link($this->route, $token, true));
			}
		}

		$data['error_warning'] = $data['error_warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['mark_paid'] = html_entity_decode($this->url->link($this->route . '/markPaid', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=total', true);

		$saved = $this->model_setting_setting->getSetting('total_partialpayment');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['total_partialpayment_customer_groups'] = array_map('intval', (array)$data['total_partialpayment_customer_groups']);

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['ledger'] = array();
		foreach ($this->model()->getLedger() as $row) {
			$curr = $row['currency_code'] ?: $this->config->get('config_currency');
			$data['ledger'][] = array(
				'partial_id'   => (int)$row['partial_id'],
				'order_id'     => (int)$row['order_id'],
				'order_href'   => $this->url->link('sale/order/info', $token . '&order_id=' . (int)$row['order_id'], true),
				'customer'     => trim($row['firstname'] . ' ' . $row['lastname']),
				'email'        => $row['email'],
				'full_total'   => $this->currency->format((float)$row['full_total'], $curr),
				'deposit_paid' => $this->currency->format((float)$row['deposit_paid'], $curr),
				'balance_due'  => $this->currency->format((float)$row['balance_due'], $curr),
				'status'       => $row['status'],
				'date_added'   => $row['date_added']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, array_merge($this->language->all(), $data)));
	}

	public function markPaid(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->markPaid((int)($this->request->post['partial_id'] ?? 0));
			$json['success'] = true;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderInfo(&$route, &$data, &$output): void {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		if (!$order_id) return;
		$this->model()->ensureTables();
		$row = $this->model()->getByOrder($order_id);
		if (!$row) return;
		$curr = $row['currency_code'] ?: $this->config->get('config_currency');
		$html = '<div class="alert ' . ($row['status'] === 'paid' ? 'alert-success' : 'alert-warning') . '"><i class="fa fa-coins"></i> <strong>Partial Payment Order:</strong> Full Total ' . htmlspecialchars($this->currency->format((float)$row['full_total'], $curr)) . ' | Deposit ' . htmlspecialchars($this->currency->format((float)$row['deposit_paid'], $curr)) . ' | Remaining Balance Due: <strong>' . htmlspecialchars($this->currency->format((float)$row['balance_due'], $curr)) . '</strong> (' . strtoupper(htmlspecialchars($row['status'])) . ')</div>';
		$header = strpos($output, '<div class="page-header">');
		$first = $header !== false ? strpos($output, '<div class="container-fluid">', $header) : false;
		$second = $first !== false ? strpos($output, '<div class="container-fluid">', $first + 1) : false;
		if ($second !== false) {
			$output = substr_replace($output, $html, $second + strlen('<div class="container-fluid">'), 0);
		}
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$events = array(
			'partialpayment_confirm'      => array('catalog/view/checkout/confirm/after', 'extension/checkout/partialpayment/confirmView'),
			'partialpayment_add_order'    => array('catalog/model/checkout/order/addOrder/after', 'extension/checkout/partialpayment/addOrder'),
			'partialpayment_success'      => array('catalog/controller/checkout/success/before', 'extension/checkout/partialpayment/success'),
			'partialpayment_mail'         => array('catalog/view/mail/order_add/before', 'extension/checkout/partialpayment/mail'),
			'partialpayment_account_info' => array('catalog/view/account/order_info/after', 'extension/checkout/partialpayment/accountOrderInfo'),
			'partialpayment_admin_info'   => array('admin/view/sale/order_info/after', $this->route . '/adminOrderInfo')
		);
		foreach ($events as $code => list($trigger, $action)) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $trigger, $action);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_partialpayment', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array('partialpayment_confirm', 'partialpayment_add_order', 'partialpayment_success', 'partialpayment_mail', 'partialpayment_account_info', 'partialpayment_admin_info') as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

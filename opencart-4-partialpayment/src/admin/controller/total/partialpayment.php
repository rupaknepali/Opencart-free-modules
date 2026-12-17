<?php
namespace Opencart\Admin\Controller\Extension\Partialpayment\Total;
/**
 * PartialPayment: deposit settings, balance-due ledger, and admin/customer order notices.
 */
class Partialpayment extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/partialpayment/total/partialpayment';

	private array $defaults = [
		'total_partialpayment_status'          => 0,
		'total_partialpayment_sort_order'      => 8,
		'total_partialpayment_mode'            => 'optional',
		'total_partialpayment_deposit_type'    => 'P',
		'total_partialpayment_deposit_value'   => 30,
		'total_partialpayment_min_total'       => 100,
		'total_partialpayment_customer_groups' => []
	];

	private function model(): object {
		$this->load->model($this->route);
		return $this->model_extension_partialpayment_total_partialpayment;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['mark_paid'] = html_entity_decode($this->url->link($this->route . '.markPaid', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_partialpayment');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['total_partialpayment_customer_groups'] = array_map('intval', (array)$data['total_partialpayment_customer_groups']);

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['ledger'] = [];
		foreach ($this->model()->getLedger() as $row) {
			$curr = $row['currency_code'] ?: $this->config->get('config_currency');
			$data['ledger'][] = [
				'partial_id'   => (int)$row['partial_id'],
				'order_id'     => (int)$row['order_id'],
				'order_href'   => $this->url->link('sale/order.info', $token . '&order_id=' . (int)$row['order_id']),
				'customer'     => trim($row['firstname'] . ' ' . $row['lastname']),
				'email'        => $row['email'],
				'full_total'   => $this->currency->format((float)$row['full_total'], $curr),
				'deposit_paid' => $this->currency->format((float)$row['deposit_paid'], $curr),
				'balance_due'  => $this->currency->format((float)$row['balance_due'], $curr),
				'status'       => $row['status'],
				'date_added'   => $row['date_added']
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
			$dtype = ($post['total_partialpayment_deposit_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$dval = max(0.01, (float)($post['total_partialpayment_deposit_value'] ?? 30));
			if ($dtype === 'P' && $dval >= 100) {
				$json['error'] = $this->language->get('error_percent');
			} else {
				$this->load->model('setting/setting');
				$this->model_setting_setting->editSetting('total_partialpayment', [
					'total_partialpayment_status'          => (int)!empty($post['total_partialpayment_status']),
					'total_partialpayment_sort_order'      => (int)($post['total_partialpayment_sort_order'] ?? 8),
					'total_partialpayment_mode'            => ($post['total_partialpayment_mode'] ?? 'optional') === 'mandatory' ? 'mandatory' : 'optional',
					'total_partialpayment_deposit_type'    => $dtype,
					'total_partialpayment_deposit_value'   => $dval,
					'total_partialpayment_min_total'       => max(0, (float)($post['total_partialpayment_min_total'] ?? 0)),
					'total_partialpayment_customer_groups' => array_values(array_unique(array_map('intval', (array)($post['total_partialpayment_customer_groups'] ?? []))))
				]);
				$json['success'] = $this->language->get('text_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function markPaid(): void {
		$this->load->language($this->route);
		$json = [];
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->markPaid((int)($this->request->post['partial_id'] ?? 0));
			$json['success'] = true;
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderInfo(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($this->request->get['order_id'] ?? 0);
		if (!$order_id) {
			return;
		}
		$this->model()->ensureTables();
		$row = $this->model()->getByOrder($order_id);
		if (!$row) {
			return;
		}
		$curr = $row['currency_code'] ?: $this->config->get('config_currency');
		$html = '<div class="alert ' . ($row['status'] === 'paid' ? 'alert-success' : 'alert-warning') . '"><i class="fa-solid fa-coins me-1"></i> <strong>Partial Payment Order:</strong> Full Total ' . htmlspecialchars($this->currency->format((float)$row['full_total'], $curr)) . ' | Deposit ' . htmlspecialchars($this->currency->format((float)$row['deposit_paid'], $curr)) . ' | Remaining Balance Due: <strong>' . htmlspecialchars($this->currency->format((float)$row['balance_due'], $curr)) . '</strong> (' . strtoupper(htmlspecialchars($row['status'])) . ')</div>';

		$header = strpos($output, '<div class="page-header">');
		$first = $header !== false ? strpos($output, '<div class="container-fluid">', $header) : false;
		$second = $first !== false ? strpos($output, '<div class="container-fluid">', $first + 1) : false;
		if ($second !== false) {
			$output = substr_replace($output, $html, $second + strlen('<div class="container-fluid">'), 0);
		}
	}

	private function events(): array {
		return [
			'partialpayment_checkout'     => ['catalog/view/checkout/checkout/after', 'extension/partialpayment/checkout/partialpayment.checkout'],
			'partialpayment_add_order'    => ['catalog/model/checkout/order.addOrder/after', 'extension/partialpayment/checkout/partialpayment.addOrder'],
			'partialpayment_edit_order'   => ['catalog/model/checkout/order.editOrder/after', 'extension/partialpayment/checkout/partialpayment.editOrder'],
			'partialpayment_success'      => ['catalog/controller/checkout/success/before', 'extension/partialpayment/checkout/partialpayment.success'],
			'partialpayment_mail'         => ['catalog/view/mail/order_add/before', 'extension/partialpayment/checkout/partialpayment.mail'],
			'partialpayment_account_info' => ['catalog/view/account/order_info/after', 'extension/partialpayment/checkout/partialpayment.accountOrderInfo'],
			'partialpayment_admin_info'   => ['admin/view/sale/order_info/after', $this->route . '.adminOrderInfo']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'PartialPayment Deposit & Balance Ledger',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_partialpayment', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

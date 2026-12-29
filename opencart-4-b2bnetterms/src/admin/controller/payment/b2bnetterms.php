<?php
namespace Opencart\Admin\Controller\Extension\B2bnetterms\Payment;

/**
 * Class B2bnetterms
 *
 * @package Opencart\Admin\Controller\Extension\B2bnetterms\Payment
 */
class B2bnetterms extends \Opencart\System\Engine\Controller {
	/**
	 * Index
	 *
	 * @return void
	 */
	public function index(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		$this->document->setTitle($this->language->get('heading_title'));

		$data['breadcrumbs'] = [];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'])
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment')
		];

		$data['breadcrumbs'][] = [
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/b2bnetterms/payment/b2bnetterms', 'user_token=' . $this->session->data['user_token'])
		];

		$data['save'] = $this->url->link('extension/b2bnetterms/payment/b2bnetterms.save', 'user_token=' . $this->session->data['user_token']);
		$data['save_account'] = $this->url->link('extension/b2bnetterms/payment/b2bnetterms.saveAccount', 'user_token=' . $this->session->data['user_token']);
		$data['save_subaccount'] = $this->url->link('extension/b2bnetterms/payment/b2bnetterms.saveSubaccount', 'user_token=' . $this->session->data['user_token']);
		$data['mark_paid'] = $this->url->link('extension/b2bnetterms/payment/b2bnetterms.markPaid', 'user_token=' . $this->session->data['user_token']);
		$data['back'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment');

		$this->load->model('setting/setting');
		$settings = $this->model_setting_setting->getSetting('payment_b2bnetterms');

		$defaults = [
			'payment_b2bnetterms_status'               => 0,
			'payment_b2bnetterms_order_status_id'      => 1,
			'payment_b2bnetterms_paid_status_id'       => 5,
			'payment_b2bnetterms_default_net_days'     => 30,
			'payment_b2bnetterms_default_credit_limit' => 5000.00,
			'payment_b2bnetterms_require_po'           => 1,
			'payment_b2bnetterms_allowed_group_ids'    => '1',
			'payment_b2bnetterms_sort_order'           => 5
		];

		foreach ($defaults as $key => $default) {
			$data[$key] = array_key_exists($key, $settings) ? $settings[$key] : $default;
		}

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('extension/b2bnetterms/payment/b2bnetterms');

		$accounts = $this->model_extension_b2bnetterms_payment_b2bnetterms->getCreditAccounts();
		$data['credit_accounts'] = [];

		foreach ($accounts as $account) {
			$limit = (float)$account['credit_limit'];
			$used = (float)$account['used_balance'];
			$available = max(0, $limit - $used);

			$data['credit_accounts'][] = [
				'account_id'       => (int)$account['account_id'],
				'customer_id'      => (int)$account['customer_id'],
				'customer_name'    => $account['customer_name'] ?: ('Customer #' . (int)$account['customer_id']),
				'email'            => $account['email'] ?? '',
				'company_name'     => $account['company_name'],
				'credit_limit'     => number_format($limit, 2, '.', ''),
				'used_balance'     => number_format($used, 2, '.', ''),
				'available_credit' => number_format($available, 2, '.', ''),
				'net_days'         => (int)$account['net_days'],
				'status'           => (int)$account['status'],
				'updated_at'       => $account['updated_at']
			];
		}

		$subaccounts = $this->model_extension_b2bnetterms_payment_b2bnetterms->getSubaccounts();
		$data['subaccounts'] = [];

		foreach ($subaccounts as $sub) {
			$data['subaccounts'][] = [
				'sub_id'             => (int)$sub['sub_id'],
				'parent_customer_id' => (int)$sub['parent_customer_id'],
				'parent_name'        => $sub['parent_name'] ?: ('Customer #' . (int)$sub['parent_customer_id']),
				'sub_email'          => $sub['sub_email'],
				'spend_limit'        => number_format((float)$sub['spend_limit'], 2, '.', ''),
				'status'             => (int)$sub['status'],
				'created_at'         => $sub['created_at']
			];
		}

		$net_orders = $this->model_extension_b2bnetterms_payment_b2bnetterms->getNetOrders();
		$data['net_orders'] = [];

		foreach ($net_orders as $order) {
			$data['net_orders'][] = [
				'net_order_id'  => (int)$order['net_order_id'],
				'order_id'      => (int)$order['order_id'],
				'order_href'    => $this->url->link('sale/order.info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$order['order_id']),
				'customer_id'   => (int)$order['customer_id'],
				'customer_name' => $order['customer_name'] ?: ('Customer #' . (int)$order['customer_id']),
				'company_name'  => $order['company_name'] ?? '',
				'po_number'     => $order['po_number'],
				'amount'        => number_format((float)$order['amount'], 2, '.', ''),
				'due_date'      => $order['due_date'],
				'paid_status'   => (int)$order['paid_status'],
				'paid_at'       => $order['paid_at'] ?? '',
				'created_at'    => $order['created_at']
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/b2bnetterms/payment/b2bnetterms', $data));
	}

	/**
	 * Save extension settings.
	 *
	 * @return void
	 */
	public function save(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('payment_b2bnetterms', $this->request->post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Save or update a B2B credit account.
	 *
	 * @return void
	 */
	public function saveAccount(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$customer_id = (int)($this->request->post['customer_id'] ?? 0);

		if ($customer_id <= 0) {
			$json['error'] = $this->language->get('error_customer_id');
		}

		if (!$json) {
			$this->load->model('extension/b2bnetterms/payment/b2bnetterms');

			$this->model_extension_b2bnetterms_payment_b2bnetterms->saveCreditAccount([
				'customer_id'  => $customer_id,
				'company_name' => $this->request->post['company_name'] ?? '',
				'credit_limit' => (float)($this->request->post['credit_limit'] ?? 0),
				'net_days'     => (int)($this->request->post['net_days'] ?? 30),
				'status'       => (int)($this->request->post['status'] ?? 1)
			]);

			$json['success'] = $this->language->get('text_account_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Save or update a company sub-account.
	 *
	 * @return void
	 */
	public function saveSubaccount(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$parent_customer_id = (int)($this->request->post['parent_customer_id'] ?? 0);
		$sub_email = trim((string)($this->request->post['sub_email'] ?? ''));

		if ($parent_customer_id <= 0 || !filter_var($sub_email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = $this->language->get('error_subaccount');
		}

		if (!$json) {
			$this->load->model('extension/b2bnetterms/payment/b2bnetterms');

			$this->model_extension_b2bnetterms_payment_b2bnetterms->saveSubaccount([
				'parent_customer_id' => $parent_customer_id,
				'sub_email'          => $sub_email,
				'spend_limit'        => (float)($this->request->post['spend_limit'] ?? 0),
				'status'             => (int)($this->request->post['status'] ?? 1)
			]);

			$json['success'] = $this->language->get('text_subaccount_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Mark a net-terms order as paid and restore credit balance.
	 *
	 * @return void
	 */
	public function markPaid(): void {
		$this->load->language('extension/b2bnetterms/payment/b2bnetterms');

		$json = [];

		if (!$this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$net_order_id = (int)($this->request->post['net_order_id'] ?? 0);

		if (!$json) {
			$this->load->model('extension/b2bnetterms/payment/b2bnetterms');
			$order = $this->model_extension_b2bnetterms_payment_b2bnetterms->markOrderPaid($net_order_id);

			if (!$order) {
				$json['error'] = $this->language->get('error_order_not_found');
			} else {
				$paid_status_id = (int)$this->config->get('payment_b2bnetterms_paid_status_id');

				if ($paid_status_id > 0 && !empty($order['order_id'])) {
					$this->db->query("
						UPDATE `" . DB_PREFIX . "order`
						SET `order_status_id` = '" . $paid_status_id . "',
							`date_modified` = NOW()
						WHERE `order_id` = '" . (int)$order['order_id'] . "'
					");

					$this->db->query("
						INSERT INTO `" . DB_PREFIX . "order_history`
						SET `order_id` = '" . (int)$order['order_id'] . "',
							`order_status_id` = '" . $paid_status_id . "',
							`notify` = '0',
							`comment` = 'B2B Net Terms invoice marked as paid.',
							`date_added` = NOW()
					");
				}

				$json['success'] = $this->language->get('text_order_paid');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install
	 *
	 * @return void
	 */
	public function install(): void {
		if ($this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$this->load->model('extension/b2bnetterms/payment/b2bnetterms');
			$this->model_extension_b2bnetterms_payment_b2bnetterms->install();
		}
	}

	/**
	 * Uninstall
	 *
	 * @return void
	 */
	public function uninstall(): void {
		if ($this->user->hasPermission('modify', 'extension/b2bnetterms/payment/b2bnetterms')) {
			$this->load->model('extension/b2bnetterms/payment/b2bnetterms');
			$this->model_extension_b2bnetterms_payment_b2bnetterms->uninstall();
		}
	}
}

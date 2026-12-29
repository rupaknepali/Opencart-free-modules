<?php
class ControllerExtensionPaymentB2bnetterms extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/payment/b2bnetterms');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$this->model_setting_setting->editSetting('payment_b2bnetterms', $this->request->post);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true));
		}

		if (isset($this->error['warning'])) {
			$data['error_warning'] = $this->error['warning'];
		} else {
			$data['error_warning'] = '';
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/payment/b2bnetterms', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/payment/b2bnetterms', 'user_token=' . $this->session->data['user_token'], true);
		$data['save_account'] = str_replace('&amp;', '&', $this->url->link('extension/payment/b2bnetterms/saveAccount', 'user_token=' . $this->session->data['user_token'], true));
		$data['save_subaccount'] = str_replace('&amp;', '&', $this->url->link('extension/payment/b2bnetterms/saveSubaccount', 'user_token=' . $this->session->data['user_token'], true));
		$data['mark_paid'] = str_replace('&amp;', '&', $this->url->link('extension/payment/b2bnetterms/markPaid', 'user_token=' . $this->session->data['user_token'], true));
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=payment', true);

		$settings = $this->model_setting_setting->getSetting('payment_b2bnetterms');

		$defaults = array(
			'payment_b2bnetterms_status'               => 0,
			'payment_b2bnetterms_order_status_id'      => 1,
			'payment_b2bnetterms_paid_status_id'       => 5,
			'payment_b2bnetterms_default_net_days'     => 30,
			'payment_b2bnetterms_default_credit_limit' => 5000.00,
			'payment_b2bnetterms_require_po'           => 1,
			'payment_b2bnetterms_allowed_group_ids'    => '1',
			'payment_b2bnetterms_sort_order'           => 5
		);

		foreach ($defaults as $key => $default) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (array_key_exists($key, $settings)) {
				$data[$key] = $settings[$key];
			} else {
				$data[$key] = $default;
			}
		}

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('extension/payment/b2bnetterms');

		$accounts = $this->model_extension_payment_b2bnetterms->getCreditAccounts();
		$data['credit_accounts'] = array();

		foreach ($accounts as $account) {
			$limit = (float)$account['credit_limit'];
			$used = (float)$account['used_balance'];
			$available = max(0, $limit - $used);

			$data['credit_accounts'][] = array(
				'account_id'       => (int)$account['account_id'],
				'customer_id'      => (int)$account['customer_id'],
				'customer_name'    => $account['customer_name'] ? $account['customer_name'] : ('Customer #' . (int)$account['customer_id']),
				'email'            => isset($account['email']) ? $account['email'] : '',
				'company_name'     => $account['company_name'],
				'credit_limit'     => number_format($limit, 2, '.', ''),
				'used_balance'     => number_format($used, 2, '.', ''),
				'available_credit' => number_format($available, 2, '.', ''),
				'net_days'         => (int)$account['net_days'],
				'status'           => (int)$account['status'],
				'updated_at'       => $account['updated_at']
			);
		}

		$subaccounts = $this->model_extension_payment_b2bnetterms->getSubaccounts();
		$data['subaccounts'] = array();

		foreach ($subaccounts as $sub) {
			$data['subaccounts'][] = array(
				'sub_id'             => (int)$sub['sub_id'],
				'parent_customer_id' => (int)$sub['parent_customer_id'],
				'parent_name'        => $sub['parent_name'] ? $sub['parent_name'] : ('Customer #' . (int)$sub['parent_customer_id']),
				'sub_email'          => $sub['sub_email'],
				'spend_limit'        => number_format((float)$sub['spend_limit'], 2, '.', ''),
				'status'             => (int)$sub['status'],
				'created_at'         => $sub['created_at']
			);
		}

		$net_orders = $this->model_extension_payment_b2bnetterms->getNetOrders();
		$data['net_orders'] = array();

		foreach ($net_orders as $order) {
			$data['net_orders'][] = array(
				'net_order_id'  => (int)$order['net_order_id'],
				'order_id'      => (int)$order['order_id'],
				'order_href'    => $this->url->link('sale/order/info', 'user_token=' . $this->session->data['user_token'] . '&order_id=' . (int)$order['order_id'], true),
				'customer_id'   => (int)$order['customer_id'],
				'customer_name' => $order['customer_name'] ? $order['customer_name'] : ('Customer #' . (int)$order['customer_id']),
				'company_name'  => isset($order['company_name']) ? $order['company_name'] : '',
				'po_number'     => $order['po_number'],
				'amount'        => number_format((float)$order['amount'], 2, '.', ''),
				'due_date'      => $order['due_date'],
				'paid_status'   => (int)$order['paid_status'],
				'paid_at'       => isset($order['paid_at']) ? $order['paid_at'] : '',
				'created_at'    => $order['created_at']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/payment/b2bnetterms', $data));
	}

	public function saveAccount() {
		$this->load->language('extension/payment/b2bnetterms');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$customer_id = isset($this->request->post['customer_id']) ? (int)$this->request->post['customer_id'] : 0;

		if ($customer_id <= 0) {
			$json['error'] = $this->language->get('error_customer_id');
		}

		if (!$json) {
			$this->load->model('extension/payment/b2bnetterms');

			$this->model_extension_payment_b2bnetterms->saveCreditAccount(array(
				'customer_id'  => $customer_id,
				'company_name' => isset($this->request->post['company_name']) ? $this->request->post['company_name'] : '',
				'credit_limit' => isset($this->request->post['credit_limit']) ? (float)$this->request->post['credit_limit'] : 0,
				'net_days'     => isset($this->request->post['net_days']) ? (int)$this->request->post['net_days'] : 30,
				'status'       => isset($this->request->post['status']) ? (int)$this->request->post['status'] : 1
			));

			$json['success'] = $this->language->get('text_account_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function saveSubaccount() {
		$this->load->language('extension/payment/b2bnetterms');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$parent_customer_id = isset($this->request->post['parent_customer_id']) ? (int)$this->request->post['parent_customer_id'] : 0;
		$sub_email = isset($this->request->post['sub_email']) ? trim((string)$this->request->post['sub_email']) : '';

		if ($parent_customer_id <= 0 || !filter_var($sub_email, FILTER_VALIDATE_EMAIL)) {
			$json['error'] = $this->language->get('error_subaccount');
		}

		if (!$json) {
			$this->load->model('extension/payment/b2bnetterms');

			$this->model_extension_payment_b2bnetterms->saveSubaccount(array(
				'parent_customer_id' => $parent_customer_id,
				'sub_email'          => $sub_email,
				'spend_limit'        => isset($this->request->post['spend_limit']) ? (float)$this->request->post['spend_limit'] : 0,
				'status'             => isset($this->request->post['status']) ? (int)$this->request->post['status'] : 1
			));

			$json['success'] = $this->language->get('text_subaccount_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function markPaid() {
		$this->load->language('extension/payment/b2bnetterms');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$net_order_id = isset($this->request->post['net_order_id']) ? (int)$this->request->post['net_order_id'] : 0;

		if (!$json) {
			$this->load->model('extension/payment/b2bnetterms');
			$order = $this->model_extension_payment_b2bnetterms->markOrderPaid($net_order_id);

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

	public function install() {
		if ($this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$this->load->model('extension/payment/b2bnetterms');
			$this->model_extension_payment_b2bnetterms->install();
		}
	}

	public function uninstall() {
		if ($this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$this->load->model('extension/payment/b2bnetterms');
			$this->model_extension_payment_b2bnetterms->uninstall();
		}
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/payment/b2bnetterms')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}
}

<?php
/**
 * Admin Controller for CashbackWallet on OpenCart 3.0.x.
 */
class ControllerExtensionTotalCashbackwallet extends Controller {
	private $route = 'extension/total/cashbackwallet';

	private $defaults = array(
		'total_cashbackwallet_status'         => 0,
		'total_cashbackwallet_percent'        => 5.0,
		'total_cashbackwallet_min_subtotal'   => 0.0,
		'total_cashbackwallet_award_statuses' => array(5),
		'total_cashbackwallet_sort_order'     => 8
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_total_cashbackwallet;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$statuses = array_values(array_unique(array_filter(array_map('intval', (array)($post['total_cashbackwallet_award_statuses'] ?? array())))));
			$this->model_setting_setting->editSetting('total_cashbackwallet', array(
				'total_cashbackwallet_status'         => (int)!empty($post['total_cashbackwallet_status']),
				'total_cashbackwallet_percent'        => max(0, min(100, (float)($post['total_cashbackwallet_percent'] ?? 5))),
				'total_cashbackwallet_min_subtotal'   => max(0, (float)($post['total_cashbackwallet_min_subtotal'] ?? 0)),
				'total_cashbackwallet_award_statuses' => $statuses,
				'total_cashbackwallet_sort_order'     => (int)($post['total_cashbackwallet_sort_order'] ?? 8)
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);
		$data['action'] = $this->url->link($this->route, $token, true);
		$data['credit_url'] = html_entity_decode($this->url->link($this->route . '/credit', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=total', true);

		$saved = $this->model_setting_setting->getSetting('total_cashbackwallet');
		foreach ($this->defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['total_cashbackwallet_award_statuses'] = array_map('intval', (array)$data['total_cashbackwallet_award_statuses']);

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$this->load->model('customer/customer');
		$data['customers'] = $this->model_customer_customer->getCustomers(array('start' => 0, 'limit' => 200));
		$data['summary'] = $this->model()->getSummary();
		$data['transactions'] = $this->model()->getTransactions(100);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function credit(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$custId = (int)($this->request->post['customer_id'] ?? 0);
			$amt = (float)($this->request->post['amount'] ?? 0);
			$desc = trim(html_entity_decode((string)($this->request->post['description'] ?? 'Manual wallet adjustment'), ENT_QUOTES, 'UTF-8'));
			if ($custId <= 0 || $amt == 0.0) $json['error'] = 'Select a customer and non-zero amount.';
			else {
				$this->model()->creditCustomer($custId, $amt, $desc ?: 'Manual wallet adjustment');
				$json['success'] = 'Wallet transaction recorded cleanly.';
			}
		} else {
			$json['error'] = 'Permission denied';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return array(
			'cashbackwallet_cart'      => array('catalog/view/checkout/cart/after', 'extension/total/cashbackwallet/widget'),
			'cashbackwallet_checkout'  => array('catalog/view/checkout/confirm/after', 'extension/total/cashbackwallet/widget'),
			'cashbackwallet_order_pre' => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/total/cashbackwallet/onOrderHistory'),
			'cashbackwallet_account'   => array('catalog/view/account/account/after', 'extension/total/cashbackwallet/accountWallet')
		);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $pair[0], $pair[1]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_cashbackwallet', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}
}

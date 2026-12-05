<?php
/**
 * Order Tracking for OpenCart 3.0.x: add carrier tracking numbers to orders, notify the customer through
 * OpenCart's own order history, and show "Track package" links in the customer account.
 */
class ControllerExtensionModuleOrdertracking extends Controller {
	private $error = array();

	/**
	 * Carriers offered on a fresh install. {tracking} is replaced with the tracking number.
	 */
	private function defaultCarriers() {
		return array(
			array('name' => 'USPS', 'url' => 'https://tools.usps.com/go/TrackConfirmAction?tLabels={tracking}'),
			array('name' => 'UPS', 'url' => 'https://www.ups.com/track?tracknum={tracking}'),
			array('name' => 'FedEx', 'url' => 'https://www.fedex.com/fedextrack/?trknbr={tracking}'),
			array('name' => 'DHL Express', 'url' => 'https://www.dhl.com/global-en/home/tracking/tracking-express.html?submit=1&tracking-id={tracking}'),
			array('name' => 'Royal Mail', 'url' => 'https://www.royalmail.com/track-your-item#/tracking-results/{tracking}'),
			array('name' => 'Canada Post', 'url' => 'https://www.canadapost-postescanada.ca/track-reperez/en#/search?searchFor={tracking}'),
			array('name' => 'Australia Post', 'url' => 'https://auspost.com.au/mypost/track/details/{tracking}'),
			array('name' => 'Other (17TRACK)', 'url' => 'https://t.17track.net/en#nums={tracking}')
		);
	}

	public function index() {
		$this->load->language('extension/module/ordertracking');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		$carriers = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$carriers = $this->cleanCarriers(isset($this->request->post['module_ordertracking_carriers']) ? $this->request->post['module_ordertracking_carriers'] : array());

			if ($this->validate($carriers)) {
				$post = $this->request->post;
				$post['module_ordertracking_carriers'] = $carriers;

				$this->model_setting_setting->editSetting('module_ordertracking', $post);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
			}
		}

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/ordertracking', $token, true))
		);

		$data['action'] = $this->url->link('extension/module/ordertracking', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_carrier'] = isset($this->error['carrier']) ? $this->error['carrier'] : array();

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$shipped = 0;

		foreach ($data['order_statuses'] as $order_status) {
			if (utf8_strtolower($order_status['name']) == 'shipped') {
				$shipped = (int)$order_status['order_status_id'];
			}
		}

		$defaults = array(
			'status'          => 0,
			'carriers'        => $this->defaultCarriers(),
			'order_status_id' => $shipped,
			'notify'          => 1,
			'comment'         => $this->language->get('text_default_comment')
		);

		// Config::get() returns null for settings that were never saved, so check what's actually stored.
		$saved = $this->model_setting_setting->getSetting('module_ordertracking');

		foreach ($defaults as $key => $value) {
			$name = 'module_ordertracking_' . $key;

			if ($this->request->server['REQUEST_METHOD'] == 'POST') {
				$data[$name] = isset($this->request->post[$name]) ? $this->request->post[$name] : $value;
			} else {
				$data[$name] = array_key_exists($name, $saved) ? $saved[$name] : $value;
			}
		}

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$data['module_ordertracking_carriers'] = $carriers;
		}

		if (!is_array($data['module_ordertracking_carriers'])) {
			$data['module_ordertracking_carriers'] = array();
		}

		$data['module_ordertracking_carriers'] = array_values($data['module_ordertracking_carriers']);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/ordertracking', $data));
	}

	/**
	 * Drops empty rows. Values stay HTML-encoded, as OpenCart stores posted settings.
	 */
	private function cleanCarriers($rows) {
		$carriers = array();

		foreach ((array)$rows as $carrier) {
			$name = trim(isset($carrier['name']) ? (string)$carrier['name'] : '');
			$url = trim(isset($carrier['url']) ? (string)$carrier['url'] : '');

			if ($name === '' && ($url === '' || $url === 'https://')) {
				continue;
			}

			$carriers[] = array('name' => $name, 'url' => $url);
		}

		return $carriers;
	}

	protected function validate($carriers) {
		if (!$this->user->hasPermission('modify', 'extension/module/ordertracking')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		foreach ($carriers as $row => $carrier) {
			// Only http(s) links, and they must contain the placeholder or every package gets the same link.
			if ($carrier['name'] === '' || !preg_match('#^https?://#i', html_entity_decode($carrier['url'], ENT_QUOTES, 'UTF-8')) || strpos($carrier['url'], '{tracking}') === false) {
				$this->error['carrier'][$row] = $this->language->get('error_carrier');
			}
		}

		if (!$carriers) {
			$this->error['warning'] = $this->language->get('error_carriers');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	/**
	 * Event: admin/view/sale/order_info/after. Adds the Shipment tracking panel above the History panel.
	 */
	public function orderInfo(&$route, &$args, &$output) {
		if (!$this->config->get('module_ordertracking_status') || empty($this->request->get['order_id'])) {
			return;
		}

		$this->load->language('extension/module/ordertracking');

		$order_id = (int)$this->request->get['order_id'];

		$data = $this->language->all();
		$data['order_id'] = $order_id;
		$data['user_token'] = $this->session->data['user_token'];
		$data['carriers'] = array_values((array)$this->config->get('module_ordertracking_carriers'));
		$data['order_status_id'] = (int)$this->config->get('module_ordertracking_order_status_id');
		$data['notify'] = (int)$this->config->get('module_ordertracking_notify');
		$data['list'] = $this->getList($order_id);
		$data['can_modify'] = $this->user->hasPermission('modify', 'sale/order');

		$html = $this->load->view('extension/module/ordertracking_order', $data);

		// Insert before the panel that holds the order history (the one with the comment icon).
		if (preg_match('#<div class="panel panel-default">\s*<div class="panel-heading">\s*<h3 class="panel-title"><i class="fa fa-comment-o"></i>#', $output, $match, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $html, $match[0][1], 0);
		} elseif (($position = strpos($output, '<div id="history">')) !== false) {
			$output = substr_replace($output, $html, $position, 0);
		}
	}

	private function getList($order_id) {
		$this->load->language('extension/module/ordertracking');
		$this->load->model('extension/module/ordertracking');

		$data = $this->language->all();
		$data['trackings'] = array();

		foreach ($this->model_extension_module_ordertracking->getTrackings($order_id) as $tracking) {
			$data['trackings'][] = array(
				'order_tracking_id' => $tracking['order_tracking_id'],
				'carrier'           => $tracking['carrier'],
				'tracking_number'   => $tracking['tracking_number'],
				'url'               => $tracking['url'],
				'date_added'        => date($this->language->get('datetime_format'), strtotime($tracking['date_added']))
			);
		}

		$data['can_modify'] = $this->user->hasPermission('modify', 'sale/order');

		return $this->load->view('extension/module/ordertracking_list', $data);
	}

	/**
	 * AJAX: save a tracking number. Returns the history comment so the page can add it
	 * through OpenCart's own order history form (which sends the customer email).
	 */
	public function add() {
		$this->load->language('extension/module/ordertracking');

		$json = array();

		$order_id = isset($this->request->post['order_id']) ? (int)$this->request->post['order_id'] : 0;
		$carrier_key = isset($this->request->post['carrier']) ? (int)$this->request->post['carrier'] : -1;
		$tracking_number = trim(isset($this->request->post['tracking_number']) ? (string)$this->request->post['tracking_number'] : '');

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		}

		$this->load->model('sale/order');

		if (!$json && !$this->model_sale_order->getOrder($order_id)) {
			$json['error'] = $this->language->get('error_order');
		}

		$carriers = array_values((array)$this->config->get('module_ordertracking_carriers'));

		if (!$json && !isset($carriers[$carrier_key])) {
			$json['error'] = $this->language->get('error_carrier_select');
		}

		// Tracking numbers are letters, digits, spaces and dashes. Spaces and dashes are removed for the link.
		if (!$json && !preg_match('/^[A-Za-z0-9 \-]{4,40}$/', $tracking_number)) {
			$json['error'] = $this->language->get('error_tracking');
		}

		if (!$json) {
			$carrier = $carriers[$carrier_key];
			$clean = strtoupper(str_replace(array(' ', '-'), '', $tracking_number));
			$url = str_replace('{tracking}', rawurlencode($clean), html_entity_decode($carrier['url'], ENT_QUOTES, 'UTF-8'));
			$name = html_entity_decode($carrier['name'], ENT_QUOTES, 'UTF-8');

			$this->load->model('extension/module/ordertracking');

			$this->model_extension_module_ordertracking->addTracking($order_id, $name, $clean, $url);

			$comment = html_entity_decode((string)$this->config->get('module_ordertracking_comment'), ENT_QUOTES, 'UTF-8');

			$json['comment'] = str_replace(array('{carrier}', '{tracking}', '{url}'), array($name, $clean, $url), $comment);
			$json['list'] = $this->getList($order_id);
			$json['success'] = $this->language->get('text_added');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function remove() {
		$this->load->language('extension/module/ordertracking');

		$json = array();

		if (!$this->user->hasPermission('modify', 'sale/order')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('extension/module/ordertracking');

			$order_id = isset($this->request->post['order_id']) ? (int)$this->request->post['order_id'] : 0;

			$this->model_extension_module_ordertracking->deleteTracking($order_id, isset($this->request->post['order_tracking_id']) ? (int)$this->request->post['order_tracking_id'] : 0);

			$json['list'] = $this->getList($order_id);
			$json['success'] = $this->language->get('text_removed');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install() {
		$this->load->model('extension/module/ordertracking');

		$this->model_extension_module_ordertracking->install();

		$this->load->model('setting/event');

		$this->model_setting_event->addEvent('ordertracking_admin', 'admin/view/sale/order_info/after', 'extension/module/ordertracking/orderInfo');
		$this->model_setting_event->addEvent('ordertracking_account', 'catalog/view/account/order_info/after', 'extension/module/ordertracking/orderInfo');

		// OpenCart checks access per route, so every user group that can modify orders gets access to the tracking calls.
		$this->load->model('user/user_group');

		foreach ($this->model_user_user_group->getUserGroups() as $user_group) {
			$permission = $user_group['permission'] ? json_decode($user_group['permission'], true) : array();

			if (isset($permission['modify']) && in_array('sale/order', (array)$permission['modify'])) {
				$this->model_user_user_group->addPermission((int)$user_group['user_group_id'], 'access', 'extension/module/ordertracking');
			}
		}
	}

	public function uninstall() {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('ordertracking_admin');
		$this->model_setting_event->deleteEventByCode('ordertracking_account');

		// The tracking table is kept, so reinstalling doesn't lose tracking numbers already sent to customers.
	}
}

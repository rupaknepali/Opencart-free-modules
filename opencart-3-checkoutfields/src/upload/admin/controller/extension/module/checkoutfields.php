<?php
/**
 * Admin Controller for CheckoutFields on OpenCart 3.0.x.
 */
class ControllerExtensionModuleCheckoutfields extends Controller {
	private $route = 'extension/module/checkoutfields';

	private $defaults = array(
		'module_checkoutfields_status'  => 0,
		'module_checkoutfields_heading' => 'Additional Order Attributes'
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_module_checkoutfields;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('module_checkoutfields', array(
				'module_checkoutfields_status'  => (int)!empty($post['module_checkoutfields_status']),
				'module_checkoutfields_heading' => trim(html_entity_decode((string)($post['module_checkoutfields_heading'] ?? 'Additional Order Attributes'), ENT_QUOTES, 'UTF-8'))
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);
		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['add_url'] = html_entity_decode($this->url->link($this->route . '/addField', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_url'] = html_entity_decode($this->url->link($this->route . '/deleteField', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['order_link_base'] = $this->url->link('sale/order/info', $token, true);

		$saved = $this->model_setting_setting->getSetting('module_checkoutfields');
		foreach ($this->defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['fields'] = $this->model()->getFields();
		$data['submissions'] = $this->model()->getRecentSubmissions(60);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function addField(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$p = $this->request->post;
			$label = trim(html_entity_decode((string)($p['label'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($label === '') $json['error'] = 'Field label is required.';
			else {
				$type = (string)($p['type'] ?? 'text');
				if (!in_array($type, array('text', 'textarea', 'select', 'checkbox', 'date'), true)) $type = 'text';
				$this->model()->addField(array(
					'label' => $label, 'type' => $type,
					'options_text' => trim(html_entity_decode((string)($p['options_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'placeholder' => trim(html_entity_decode((string)($p['placeholder'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'required' => !empty($p['required']) ? 1 : 0, 'sort_order' => (int)($p['sort_order'] ?? 0)
				));
				$json['success'] = 'Field added.';
			}
		} else {
			$json['error'] = 'Permission denied';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteField(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->deleteField((int)($this->request->post['field_id'] ?? 0));
			$json['success'] = 'Deleted';
		} else {
			$json['error'] = 'Permission denied';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$this->model()->ensureTables();
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' ORDER BY `value_id` ASC")->rows;
		if (!$rows) return;
		$card = '<div class="panel panel-primary"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-list"></i> Custom Checkout Fields</h3></div><table class="table table-bordered"><tbody>';
		foreach ($rows as $r) $card .= '<tr><th style="width:35%;">' . htmlspecialchars((string)$r['field_label'], ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars((string)$r['field_value'], ENT_QUOTES, 'UTF-8')) . '</td></tr>';
		$card .= '</tbody></table></div>';
		$output .= $card;
	}

	private function events(): array {
		return array(
			'checkoutfields_checkout'    => array('catalog/view/checkout/confirm/after', 'extension/module/checkoutfields/widget'),
			'checkoutfields_order_save'  => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/module/checkoutfields/saveOrder'),
			'checkoutfields_cust_order'  => array('catalog/view/account/order_info/after', 'extension/module/checkoutfields/customerOrder'),
			'checkoutfields_admin_order' => array('admin/view/sale/order_info/after', 'extension/module/checkoutfields/adminOrderView')
		);
	}

	public function install(): void {
		$this->model()->seedDefaultsIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $pair[0], $pair[1]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_checkoutfields', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}
}

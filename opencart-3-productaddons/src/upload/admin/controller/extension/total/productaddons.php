<?php
/**
 * ProductAddons Admin Controller for OpenCart 3.0.x.
 */
class ControllerExtensionTotalProductaddons extends Controller {
	private $route = 'extension/total/productaddons';

	private $defaults = array(
		'total_productaddons_status'     => 0,
		'total_productaddons_heading'    => 'Custom Product Options & Setup Add-Ons',
		'total_productaddons_sort_order' => 2
	);

	private function model() { $this->load->model($this->route); return $this->model_extension_total_productaddons; }

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$this->model_setting_setting->editSetting('total_productaddons', array(
				'total_productaddons_status' => (int)!empty($post['total_productaddons_status']),
				'total_productaddons_heading' => trim(html_entity_decode((string)($post['total_productaddons_heading'] ?? 'Custom Product Options & Setup Add-Ons'), ENT_QUOTES, 'UTF-8')),
				'total_productaddons_sort_order' => (int)($post['total_productaddons_sort_order'] ?? 2)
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
		$data['add_url'] = html_entity_decode($this->url->link($this->route . '/addAddon', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_url'] = html_entity_decode($this->url->link($this->route . '/deleteAddon', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=total', true);

		$saved = $this->model_setting_setting->getSetting('total_productaddons');
		foreach ($this->defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(array('start' => 0, 'limit' => 200, 'sort' => 'pd.name'));
		$data['addons'] = $this->model()->getAddons();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function addAddon(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$p = $this->request->post;
			$title = trim(html_entity_decode((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($title === '') $json['error'] = 'Add-on title is required.';
			else {
				$this->model()->addAddon(array(
					'product_id' => (int)($p['product_id'] ?? 0), 'title' => $title,
					'type' => in_array(($p['type'] ?? 'checkbox'), array('checkbox', 'text', 'select'), true) ? $p['type'] : 'checkbox',
					'options_text' => trim(html_entity_decode((string)($p['options_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'fee_mode' => in_array(($p['fee_mode'] ?? 'flat'), array('flat', 'per_unit', 'per_char'), true) ? $p['fee_mode'] : 'flat',
					'fee_amount' => (float)($p['fee_amount'] ?? 0), 'depends_on_id' => (int)($p['depends_on_id'] ?? 0), 'sort_order' => (int)($p['sort_order'] ?? 0)
				));
				$json['success'] = 'Added';
			}
		} else $json['error'] = 'Permission denied';
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteAddon(): void {
		if ($this->user->hasPermission('modify', $this->route)) $this->model()->deleteAddon((int)($this->request->post['addon_id'] ?? 0));
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function adminOrderView(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$this->model()->ensureTables();
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "productaddons_order` WHERE `order_id` = '" . $orderId . "'")->rows;
		if (!$rows) return;
		$html = '<div class="panel panel-warning"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-magic"></i> Custom Product Add-Ons &amp; Setup Fees</h3></div><table class="table table-bordered"><thead><tr><th>Add-On</th><th>Customer Input</th><th>Mode</th><th>Fee</th></tr></thead><tbody>';
		foreach ($rows as $r) $html .= '<tr><td>' . htmlspecialchars((string)$r['title'], ENT_QUOTES, 'UTF-8') . '</td><td>' . htmlspecialchars((string)$r['entered_value'], ENT_QUOTES, 'UTF-8') . '</td><td>' . htmlspecialchars((string)$r['fee_mode'], ENT_QUOTES, 'UTF-8') . '</td><td>$' . number_format((float)$r['calculated_fee'], 2) . '</td></tr>';
		$html .= '</tbody></table></div>';
		$output .= $html;
	}

	private function events(): array {
		return array(
			'productaddons_product'     => array('catalog/view/product/product/after', 'extension/total/productaddons/productView'),
			'productaddons_order_save'  => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/total/productaddons/saveOrder'),
			'productaddons_admin_order' => array('admin/view/sale/order_info/after', 'extension/total/productaddons/adminOrderView')
		);
	}

	public function install(): void {
		$this->model()->seedDefaultsIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) { $this->model_setting_event->deleteEventByCode($code); $this->model_setting_event->addEvent($code, $pair[0], $pair[1]); }
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_productaddons', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}
}

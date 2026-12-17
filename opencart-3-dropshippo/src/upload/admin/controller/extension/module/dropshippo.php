<?php
/**
 * Admin Controller for DropshipPO on OpenCart 3.0.x.
 */
class ControllerExtensionModuleDropshippo extends Controller {
	private $route = 'extension/module/dropshippo';

	private $defaults = array(
		'module_dropshippo_status'           => 0,
		'module_dropshippo_po_prefix'        => 'PO-',
		'module_dropshippo_trigger_statuses' => array(1, 2, 5)
	);

	private function model() { $this->load->model($this->route); return $this->model_extension_module_dropshippo; }

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');
		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$statuses = array_values(array_unique(array_filter(array_map('intval', (array)($post['module_dropshippo_trigger_statuses'] ?? array())))));
			$this->model_setting_setting->editSetting('module_dropshippo', array(
				'module_dropshippo_status' => (int)!empty($post['module_dropshippo_status']),
				'module_dropshippo_po_prefix' => trim(html_entity_decode((string)($post['module_dropshippo_po_prefix'] ?? 'PO-'), ENT_QUOTES, 'UTF-8')) ?: 'PO-',
				'module_dropshippo_trigger_statuses' => $statuses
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
		$data['add_supplier_url'] = html_entity_decode($this->url->link($this->route . '/addSupplier', $token, true), ENT_QUOTES, 'UTF-8');
		$data['map_product_url'] = html_entity_decode($this->url->link($this->route . '/mapProduct', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_map_url'] = html_entity_decode($this->url->link($this->route . '/deleteMapping', $token, true), ENT_QUOTES, 'UTF-8');
		$data['mark_sent_url'] = html_entity_decode($this->url->link($this->route . '/markSent', $token, true), ENT_QUOTES, 'UTF-8');
		$data['export_po_url'] = html_entity_decode($this->url->link($this->route . '/exportCsv', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['order_link_base'] = $this->url->link('sale/order/info', $token, true);

		$saved = $this->model_setting_setting->getSetting('module_dropshippo');
		foreach ($this->defaults as $k => $v) $data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		$data['module_dropshippo_trigger_statuses'] = array_map('intval', (array)$data['module_dropshippo_trigger_statuses']);

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(array('start' => 0, 'limit' => 200, 'sort' => 'pd.name'));
		$data['suppliers'] = $this->model()->getSuppliers();
		$data['mappings'] = $this->model()->getMappings();
		$data['pos'] = $this->model()->getPurchaseOrders(100);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');
		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function addSupplier(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$name = trim(html_entity_decode((string)($this->request->post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$email = trim(html_entity_decode((string)($this->request->post['email'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($name === '' || $email === '') $json['error'] = 'Supplier name and email are required.';
			else { $this->model()->addSupplier($name, $email, (int)($this->request->post['lead_days'] ?? 2)); $json['success'] = 'Added'; }
		} else $json['error'] = 'Permission denied';
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function mapProduct(): void {
		$json = array();
		if ($this->user->hasPermission('modify', $this->route)) {
			$pid = (int)($this->request->post['product_id'] ?? 0);
			$sid = (int)($this->request->post['supplier_id'] ?? 0);
			if ($pid <= 0 || $sid <= 0) $json['error'] = 'Select both a product and supplier.';
			else { $this->model()->mapProduct($pid, $sid, trim(html_entity_decode((string)($this->request->post['supplier_sku'] ?? ''), ENT_QUOTES, 'UTF-8')), (float)($this->request->post['cost'] ?? 0)); $json['success'] = 'Mapped'; }
		} else $json['error'] = 'Permission denied';
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteMapping(): void {
		if ($this->user->hasPermission('modify', $this->route)) $this->model()->deleteMapping((int)($this->request->post['product_id'] ?? 0));
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function markSent(): void {
		if ($this->user->hasPermission('modify', $this->route)) $this->model()->markSent((int)($this->request->post['po_id'] ?? 0));
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('success' => true)));
	}

	public function exportCsv(): void {
		$pos = $this->model()->getPurchaseOrders(500);
		header('Content-Type: text/csv; charset=utf-8');
		header('Content-Disposition: attachment; filename="dropship-purchase-orders.csv"');
		$out = fopen('php://output', 'w');
		fputcsv($out, array('po_number', 'order_id', 'supplier_name', 'supplier_email', 'total_cost', 'status', 'date_added'));
		foreach ($pos as $p) fputcsv($out, array($p['po_number'], $p['order_id'], $p['supplier_name'], $p['supplier_email'], $p['total_cost'], $p['status'], $p['date_added']));
		fclose($out);
		exit;
	}

	public function adminOrderView(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$this->model()->ensureTables();
		$rows = $this->db->query("SELECT po.*, s.name AS supplier_name, s.email AS supplier_email FROM `" . DB_PREFIX . "dropshippo_po` po LEFT JOIN `" . DB_PREFIX . "dropshippo_supplier` s ON (s.supplier_id = po.supplier_id) WHERE po.order_id = '" . $orderId . "'")->rows;
		if (!$rows) return;
		$html = '<div class="panel panel-default"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-truck"></i> Dropship Supplier Purchase Orders</h3></div><table class="table table-bordered"><thead><tr><th>PO Number</th><th>Supplier</th><th>Wholesale Cost</th><th>Status</th></tr></thead><tbody>';
		foreach ($rows as $r) $html .= '<tr><td><code>' . htmlspecialchars((string)$r['po_number'], ENT_QUOTES, 'UTF-8') . '</code></td><td>' . htmlspecialchars((string)$r['supplier_name'], ENT_QUOTES, 'UTF-8') . '</td><td>$' . number_format((float)$r['total_cost'], 2) . '</td><td><span class="label label-info">' . htmlspecialchars((string)$r['status'], ENT_QUOTES, 'UTF-8') . '</span></td></tr>';
		$html .= '</tbody></table></div>';
		$output .= $html;
	}

	private function events(): array {
		return array(
			'dropshippo_order'       => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/module/dropshippo/routeOrder'),
			'dropshippo_admin_order' => array('admin/view/sale/order_info/after', 'extension/module/dropshippo/adminOrderView')
		);
	}

	public function install(): void {
		$this->model()->seedDefaultSupplierIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $pair) { $this->model_setting_event->deleteEventByCode($code); $this->model_setting_event->addEvent($code, $pair[0], $pair[1]); }
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_dropshippo', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) $this->model_setting_event->deleteEventByCode($code);
	}
}

<?php
/**
 * LicenseKeys Admin Controller for OpenCart 3.0.x.
 */
class ControllerExtensionModuleLicensekeys extends Controller {
	private $route = 'extension/module/licensekeys';

	private $defaults = array(
		'module_licensekeys_status'         => 0,
		'module_licensekeys_order_statuses' => array(5),
		'module_licensekeys_show_account'   => 1,
		'module_licensekeys_show_email'     => 1
	);

	private function model() {
		$this->load->model($this->route);
		return $this->model_extension_module_licensekeys;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$this->load->model('setting/setting');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', $this->route)) {
			$post = $this->request->post;
			$statuses = array_values(array_unique(array_filter(array_map('intval', (array)($post['module_licensekeys_order_statuses'] ?? array())))));
			$this->model_setting_setting->editSetting('module_licensekeys', array(
				'module_licensekeys_status'         => (int)!empty($post['module_licensekeys_status']),
				'module_licensekeys_order_statuses' => $statuses,
				'module_licensekeys_show_account'   => (int)!empty($post['module_licensekeys_show_account']),
				'module_licensekeys_show_email'     => (int)!empty($post['module_licensekeys_show_email'])
			));
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link($this->route, $token, true));
		}

		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);
		$data['error_warning'] = $this->session->data['error_warning'] ?? '';
		unset($this->session->data['error_warning']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['import_url'] = html_entity_decode($this->url->link($this->route . '/import', $token, true), ENT_QUOTES, 'UTF-8');
		$data['delete_url'] = html_entity_decode($this->url->link($this->route . '/deleteKey', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['order_link_base'] = $this->url->link('sale/order/info', $token, true);

		$saved = $this->model_setting_setting->getSetting('module_licensekeys');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['module_licensekeys_order_statuses'] = array_map('intval', (array)$data['module_licensekeys_order_statuses']);

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(array('start' => 0, 'limit' => 200, 'sort' => 'pd.name'));
		$data['summary'] = $this->model()->getSummary();
		$data['keys'] = $this->model()->getKeys(0, 150);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function import(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$productId = (int)($this->request->post['product_id'] ?? 0);
			$raw = html_entity_decode((string)($this->request->post['keys_text'] ?? ''), ENT_QUOTES, 'UTF-8');
			$lines = preg_split('/\r\n|\r|\n/', $raw) ?: array();
			if ($productId <= 0) {
				$json['error'] = $this->language->get('error_product');
			} elseif (!array_filter(array_map('trim', $lines))) {
				$json['error'] = $this->language->get('error_keys_empty');
			} else {
				$res = $this->model()->importKeys($productId, $lines);
				$json['success'] = sprintf($this->language->get('text_imported'), $res['added'], $res['skipped']);
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteKey(): void {
		$this->load->language($this->route);
		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteKey((int)($this->request->post['key_id'] ?? 0));
			$json['success'] = $this->language->get('text_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(&$route, &$data, &$output): void {
		$orderId = (int)($data['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) {
			return;
		}
		$this->model()->ensureTables();
		$langId = (int)$this->config->get('config_language_id');
		$rows = $this->db->query("SELECT lk.license_key, lk.date_assigned, pd.name AS product_name
			FROM `" . DB_PREFIX . "licensekeys_key` lk
			LEFT JOIN `" . DB_PREFIX . "product_description` pd ON (pd.product_id = lk.product_id AND pd.language_id = '" . $langId . "')
			WHERE lk.order_id = '" . $orderId . "' ORDER BY lk.key_id ASC")->rows;
		if (!$rows) {
			return;
		}
		$html = '<div class="panel panel-info"><div class="panel-heading"><h3 class="panel-title"><i class="fa fa-key"></i> Assigned Digital License Keys</h3></div><table class="table table-bordered"><thead><tr><th>Product</th><th>License / Serial Key</th><th>Assigned</th></tr></thead><tbody>';
		foreach ($rows as $r) {
			$html .= '<tr><td>' . htmlspecialchars((string)$r['product_name'], ENT_QUOTES, 'UTF-8') . '</td>'
				. '<td><code>' . htmlspecialchars((string)$r['license_key'], ENT_QUOTES, 'UTF-8') . '</code></td>'
				. '<td>' . htmlspecialchars((string)$r['date_assigned'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
		}
		$html .= '</tbody></table></div>';
		$output .= $html;
	}

	private function events(): array {
		return array(
			'licensekeys_assign_pre'  => array('catalog/model/checkout/order/addOrderHistory/before', 'extension/event/licensekeys/assign', -1),
			'licensekeys_assign_post' => array('catalog/model/checkout/order/addOrderHistory/after', 'extension/event/licensekeys/assign', 5),
			'licensekeys_order_mail'  => array('catalog/view/mail/order_add/after', 'extension/event/licensekeys/orderMail', 5),
			'licensekeys_account'     => array('catalog/view/account/order_info/after', 'extension/event/licensekeys/accountOrder', 5),
			'licensekeys_admin_order' => array('admin/view/sale/order_info/after', 'extension/module/licensekeys/adminOrderView', 5)
		);
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => $cfg) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent($code, $cfg[0], $cfg[1], 1, $cfg[2]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_licensekeys', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

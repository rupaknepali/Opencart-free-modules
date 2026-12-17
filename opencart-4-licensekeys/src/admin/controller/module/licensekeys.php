<?php
namespace Opencart\Admin\Controller\Extension\Licensekeys\Module;
/**
 * LicenseKeys Admin Controller: configure qualifying statuses, bulk import product serial keys,
 * view pool inventory, and render assigned keys on Admin Order Info.
 */
class Licensekeys extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/licensekeys/module/licensekeys';

	private array $defaults = [
		'module_licensekeys_status'         => 0,
		'module_licensekeys_order_statuses' => [5],
		'module_licensekeys_show_account'   => 1,
		'module_licensekeys_show_email'     => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_licensekeys_module_licensekeys;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['import_url'] = $this->url->link($this->route . '.import', $token);
		$data['delete_url'] = $this->url->link($this->route . '.deleteKey', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_licensekeys');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['module_licensekeys_order_statuses'] = array_map('intval', (array)$data['module_licensekeys_order_statuses']);

		$this->load->model('localisation/order_status');
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(['start' => 0, 'limit' => 200, 'sort' => 'pd.name']);
		$data['summary'] = $this->model()->getSummary();
		$data['keys'] = $this->model()->getKeys(0, 150);
		$data['order_link_base'] = $this->url->link('sale/order.info', $token);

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
			$statuses = array_values(array_unique(array_filter(array_map('intval', (array)($post['module_licensekeys_order_statuses'] ?? [])))));
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_licensekeys', [
				'module_licensekeys_status'         => (int)!empty($post['module_licensekeys_status']),
				'module_licensekeys_order_statuses' => $statuses,
				'module_licensekeys_show_account'   => (int)!empty($post['module_licensekeys_show_account']),
				'module_licensekeys_show_email'     => (int)!empty($post['module_licensekeys_show_email'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function import(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$productId = (int)($this->request->post['product_id'] ?? 0);
			$raw = html_entity_decode((string)($this->request->post['keys_text'] ?? ''), ENT_QUOTES, 'UTF-8');
			$lines = preg_split('/\r\n|\r|\n/', $raw) ?: [];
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
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteKey((int)($this->request->post['key_id'] ?? 0));
			$json['success'] = $this->language->get('text_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function adminOrderView(string &$route, array &$args, mixed &$output): void {
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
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
		$html = '<div class="card mb-3"><div class="card-header"><i class="fa-solid fa-key me-1"></i> Assigned Digital License Keys</div><div class="card-body p-0"><table class="table table-sm table-bordered mb-0"><thead><tr><th>Product</th><th>License / Serial Key</th><th>Assigned</th></tr></thead><tbody>';
		foreach ($rows as $r) {
			$html .= '<tr><td>' . htmlspecialchars((string)$r['product_name'], ENT_QUOTES, 'UTF-8') . '</td>'
				. '<td><code>' . htmlspecialchars((string)$r['license_key'], ENT_QUOTES, 'UTF-8') . '</code></td>'
				. '<td>' . htmlspecialchars((string)$r['date_assigned'], ENT_QUOTES, 'UTF-8') . '</td></tr>';
		}
		$html .= '</tbody></table></div></div>';
		if (str_contains($output, '<div class="card mb-3">')) {
			$output = preg_replace('/<div class="card mb-3">/', $html . '<div class="card mb-3">', $output, 1);
		} else {
			$output .= $html;
		}
	}

	private function events(): array {
		return [
			'licensekeys_assign_pre'  => ['catalog/model/checkout/order.addHistory/before', 'extension/licensekeys/event/licensekeys.assign', -1],
			'licensekeys_assign_post' => ['catalog/model/checkout/order.addHistory/after', 'extension/licensekeys/event/licensekeys.assign', 5],
			'licensekeys_order_mail'  => ['catalog/view/mail/order_add/after', 'extension/licensekeys/event/licensekeys.orderMail', 5],
			'licensekeys_account'     => ['catalog/view/account/order_info/after', 'extension/licensekeys/event/licensekeys.accountOrder', 5],
			'licensekeys_admin_order' => ['admin/view/sale/order_info/after', 'extension/licensekeys/module/licensekeys.adminOrderView', 5]
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action, $sort]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'LicenseKeys Serial Delivery & Inventory',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => $sort
			]);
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

<?php
namespace Opencart\Admin\Controller\Extension\Checkoutfields\Module;
/**
 * Admin Controller for CheckoutFields custom builder & order inspector.
 */
class Checkoutfields extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/checkoutfields/module/checkoutfields';

	private array $defaults = [
		'module_checkoutfields_status'  => 0,
		'module_checkoutfields_heading' => 'Additional Order Attributes'
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_checkoutfields_module_checkoutfields;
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
		$data['add_url'] = $this->url->link($this->route . '.addField', $token);
		$data['delete_url'] = $this->url->link($this->route . '.deleteField', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['order_link_base'] = $this->url->link('sale/order.info', $token);

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_checkoutfields');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['fields'] = $this->model()->getFields();
		$data['submissions'] = $this->model()->getRecentSubmissions(60);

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
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('module_checkoutfields', [
				'module_checkoutfields_status'  => (int)!empty($post['module_checkoutfields_status']),
				'module_checkoutfields_heading' => trim(html_entity_decode((string)($post['module_checkoutfields_heading'] ?? 'Additional Order Attributes'), ENT_QUOTES, 'UTF-8'))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addField(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$p = $this->request->post;
			$label = trim(html_entity_decode((string)($p['label'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($label === '') {
				$json['error'] = 'Field label is required.';
			} else {
				$type = (string)($p['type'] ?? 'text');
				if (!in_array($type, ['text', 'textarea', 'select', 'checkbox', 'date'], true)) {
					$type = 'text';
				}
				$this->model()->addField([
					'label'        => $label,
					'type'         => $type,
					'options_text' => trim(html_entity_decode((string)($p['options_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'placeholder'  => trim(html_entity_decode((string)($p['placeholder'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'required'     => !empty($p['required']) ? 1 : 0,
					'sort_order'   => (int)($p['sort_order'] ?? 0)
				]);
				$json['success'] = 'Custom checkout field added.';
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteField(): void {
		$this->load->language($this->route);
		$json = [];
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->deleteField((int)($this->request->post['field_id'] ?? 0));
			$json['success'] = 'Field deleted.';
		} else {
			$json['error'] = $this->language->get('error_permission');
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
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "checkoutfields_order` WHERE `order_id` = '" . $orderId . "' ORDER BY `value_id` ASC")->rows;
		if (!$rows) {
			return;
		}
		$card = '<div class="card mb-3 border-primary"><div class="card-header bg-primary text-white"><i class="fa-solid fa-list-check me-1"></i> Custom Checkout Fields</div><div class="card-body p-0"><table class="table table-sm mb-0"><tbody>';
		foreach ($rows as $r) {
			$card .= '<tr><th style="width:35%;">' . htmlspecialchars((string)$r['field_label'], ENT_QUOTES, 'UTF-8') . '</th><td>' . nl2br(htmlspecialchars((string)$r['field_value'], ENT_QUOTES, 'UTF-8')) . '</td></tr>';
		}
		$card .= '</tbody></table></div></div>';
		$pos = strpos($output, '<div class="card mb-3">');
		if ($pos !== false) {
			$output = substr_replace($output, $card, $pos, 0);
		} else {
			$output .= $card;
		}
	}

	private function events(): array {
		return [
			'checkoutfields_checkout'    => ['catalog/view/checkout/checkout/after', 'extension/checkoutfields/module/checkoutfields.widget'],
			'checkoutfields_order_save'  => ['catalog/model/checkout/order.addHistory/before', 'extension/checkoutfields/module/checkoutfields.saveOrder'],
			'checkoutfields_cust_order'  => ['catalog/view/account/order_info/after', 'extension/checkoutfields/module/checkoutfields.customerOrder'],
			'checkoutfields_admin_order' => ['admin/view/sale/order_info/after', 'extension/checkoutfields/module/checkoutfields.adminOrderView']
		];
	}

	public function install(): void {
		$this->model()->seedDefaultsIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'CheckoutFields Custom Attributes',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_checkoutfields', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

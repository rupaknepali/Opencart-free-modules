<?php
namespace Opencart\Admin\Controller\Extension\Productaddons\Total;
/**
 * ProductAddons Admin Controller (Order Total).
 */
class Productaddons extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/productaddons/total/productaddons';

	private array $defaults = [
		'total_productaddons_status'     => 0,
		'total_productaddons_heading'    => 'Custom Product Options & Setup Add-Ons',
		'total_productaddons_sort_order' => 2
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_productaddons_total_productaddons;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=total')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['add_url'] = $this->url->link($this->route . '.addAddon', $token);
		$data['delete_url'] = $this->url->link($this->route . '.deleteAddon', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_productaddons');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$this->load->model('catalog/product');
		$data['products'] = $this->model_catalog_product->getProducts(['start' => 0, 'limit' => 200, 'sort' => 'pd.name']);
		$data['addons'] = $this->model()->getAddons();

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
			$this->model_setting_setting->editSetting('total_productaddons', [
				'total_productaddons_status'     => (int)!empty($post['total_productaddons_status']),
				'total_productaddons_heading'    => trim(html_entity_decode((string)($post['total_productaddons_heading'] ?? 'Custom Product Options & Setup Add-Ons'), ENT_QUOTES, 'UTF-8')),
				'total_productaddons_sort_order' => (int)($post['total_productaddons_sort_order'] ?? 2)
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addAddon(): void {
		$json = [];
		if ($this->user->hasPermission('modify', $this->route)) {
			$p = $this->request->post;
			$title = trim(html_entity_decode((string)($p['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if ($title === '') {
				$json['error'] = 'Add-on title is required.';
			} else {
				$this->model()->addAddon([
					'product_id'    => (int)($p['product_id'] ?? 0),
					'title'         => $title,
					'type'          => in_array(($p['type'] ?? 'checkbox'), ['checkbox', 'text', 'select'], true) ? $p['type'] : 'checkbox',
					'options_text'  => trim(html_entity_decode((string)($p['options_text'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'fee_mode'      => in_array(($p['fee_mode'] ?? 'flat'), ['flat', 'per_unit', 'per_char'], true) ? $p['fee_mode'] : 'flat',
					'fee_amount'    => (float)($p['fee_amount'] ?? 0),
					'depends_on_id' => (int)($p['depends_on_id'] ?? 0),
					'sort_order'    => (int)($p['sort_order'] ?? 0)
				]);
				$json['success'] = 'Add-on rule created.';
			}
		} else {
			$json['error'] = 'Permission denied.';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteAddon(): void {
		if ($this->user->hasPermission('modify', $this->route)) {
			$this->model()->deleteAddon((int)($this->request->post['addon_id'] ?? 0));
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['success' => true]));
	}

	public function adminOrderView(string &$route, array &$args, mixed &$output): void {
		$orderId = (int)($args['order_id'] ?? ($this->request->get['order_id'] ?? 0));
		if ($orderId <= 0) return;
		$this->model()->ensureTables();
		$rows = $this->db->query("SELECT * FROM `" . DB_PREFIX . "productaddons_order` WHERE `order_id` = '" . $orderId . "'")->rows;
		if (!$rows) return;
		$html = '<div class="card mb-3 border-warning"><div class="card-header bg-warning text-dark"><i class="fa-solid fa-wand-magic-sparkles me-1"></i> Custom Product Add-Ons &amp; Setup Fees</div><div class="card-body p-0"><table class="table table-sm table-bordered mb-0"><thead><tr><th>Add-On</th><th>Customer Input</th><th>Mode</th><th>Fee</th></tr></thead><tbody>';
		foreach ($rows as $r) {
			$html .= '<tr><td>' . htmlspecialchars((string)$r['title'], ENT_QUOTES, 'UTF-8') . '</td><td>' . htmlspecialchars((string)$r['entered_value'], ENT_QUOTES, 'UTF-8') . '</td><td>' . htmlspecialchars((string)$r['fee_mode'], ENT_QUOTES, 'UTF-8') . '</td><td>$' . number_format((float)$r['calculated_fee'], 2) . '</td></tr>';
		}
		$html .= '</tbody></table></div></div>';
		$pos = strpos($output, '<div class="card mb-3">');
		if ($pos !== false) {
			$output = substr_replace($output, $html, $pos, 0);
		} else {
			$output .= $html;
		}
	}

	private function events(): array {
		return [
			'productaddons_product'     => ['catalog/view/product/product/after', 'extension/productaddons/total/productaddons.productView'],
			'productaddons_order_save'  => ['catalog/model/checkout/order.addHistory/before', 'extension/productaddons/total/productaddons.saveOrder'],
			'productaddons_admin_order' => ['admin/view/sale/order_info/after', 'extension/productaddons/total/productaddons.adminOrderView']
		];
	}

	public function install(): void {
		$this->model()->seedDefaultsIfEmpty();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'ProductAddons Conditional Customizer & Setup Fees',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_productaddons', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

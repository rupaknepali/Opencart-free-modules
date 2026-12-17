<?php
namespace Opencart\Admin\Controller\Extension\Buyxgety\Total;
/**
 * BuyXGetY: admin configuration, unlimited BOGO / tiered volume discount rules,
 * product/category scoping, customer group targeting, and redemption summary.
 */
class Buyxgety extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/buyxgety/total/buyxgety';

	private array $defaults = [
		'total_buyxgety_status'         => 0,
		'total_buyxgety_sort_order'     => 3,
		'total_buyxgety_tax_adjust'     => 1,
		'total_buyxgety_show_cart_bar'  => 1,
		'total_buyxgety_show_product'   => 1
	];

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_buyxgety_total_buyxgety;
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
		$data['add_rule'] = html_entity_decode($this->url->link($this->route . '.addRule', $token), ENT_QUOTES, 'UTF-8');
		$data['delete_rule'] = html_entity_decode($this->url->link($this->route . '.deleteRule', $token), ENT_QUOTES, 'UTF-8');
		$data['toggle_rule'] = html_entity_decode($this->url->link($this->route . '.toggleRule', $token), ENT_QUOTES, 'UTF-8');
		$data['product_autocomplete'] = html_entity_decode($this->url->link('catalog/product.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['category_autocomplete'] = html_entity_decode($this->url->link('catalog/category.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_buyxgety');
		foreach ($this->defaults as $key => $val) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $val;
		}

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$data['rules'] = $this->formatRules($this->model()->getRules());
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	private function formatRules(array $rows): array {
		$this->load->model('catalog/product');
		$this->load->model('catalog/category');

		$out = [];
		foreach ($rows as $r) {
			$pids = array_filter(array_map('intval', explode(',', (string)$r['product_ids'])));
			$cids = array_filter(array_map('intval', explode(',', (string)$r['category_ids'])));

			$pnames = [];
			foreach ($pids as $pid) {
				$p = $this->model_catalog_product->getProduct($pid);
				if ($p) {
					$pnames[] = $p['name'];
				}
			}

			$cnames = [];
			foreach ($cids as $cid) {
				$c = $this->model_catalog_category->getCategory($cid);
				if ($c) {
					$cnames[] = ($c['path'] ? $c['path'] . ' > ' : '') . $c['name'];
				}
			}

			$out[] = [
				'rule_id'       => (int)$r['rule_id'],
				'name'          => $r['name'],
				'mode'          => $r['mode'],
				'buy_qty'       => (int)$r['buy_qty'],
				'get_qty'       => (int)$r['get_qty'],
				'discount_type' => $r['discount_type'],
				'discount_val'  => (float)$r['discount_val'],
				'scope'         => $pnames ? 'Products: ' . implode(', ', $pnames) : ($cnames ? 'Categories: ' . implode(', ', $cnames) : 'All Store Products'),
				'date_start'    => $r['date_start'],
				'date_end'      => $r['date_end'],
				'sort_order'    => (int)$r['sort_order'],
				'status'        => (int)$r['status']
			];
		}

		return $out;
	}

	public function save(): void {
		$this->load->language($this->route);
		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$this->load->model('setting/setting');
			$this->model_setting_setting->editSetting('total_buyxgety', [
				'total_buyxgety_status'        => (int)!empty($post['total_buyxgety_status']),
				'total_buyxgety_sort_order'    => (int)($post['total_buyxgety_sort_order'] ?? 4),
				'total_buyxgety_tax_adjust'    => (int)!empty($post['total_buyxgety_tax_adjust']),
				'total_buyxgety_show_cart_bar' => (int)!empty($post['total_buyxgety_show_cart_bar']),
				'total_buyxgety_show_product'  => (int)!empty($post['total_buyxgety_show_product'])
			]);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addRule(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$name = trim(html_entity_decode((string)($post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$mode = ($post['mode'] ?? 'bogo') === 'tier' ? 'tier' : 'bogo';
			$buy_qty = max(1, (int)($post['buy_qty'] ?? 2));
			$get_qty = max(1, (int)($post['get_qty'] ?? 1));
			$dtype = ($post['discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$dval = max(0.01, (float)($post['discount_val'] ?? 100));

			if ($name === '') {
				$json['error'] = $this->language->get('error_rule_name');
			} elseif ($dtype === 'P' && $dval > 100) {
				$json['error'] = $this->language->get('error_percent');
			} else {
				$this->model()->addRule([
					'name'            => $name,
					'mode'            => $mode,
					'buy_qty'         => $buy_qty,
					'get_qty'         => $get_qty,
					'discount_type'   => $dtype,
					'discount_val'    => $dval,
					'product_ids'     => implode(',', array_values(array_unique(array_map('intval', (array)($post['product_ids'] ?? []))))),
					'category_ids'    => implode(',', array_values(array_unique(array_map('intval', (array)($post['category_ids'] ?? []))))),
					'customer_groups' => implode(',', array_values(array_unique(array_map('intval', (array)($post['customer_groups'] ?? []))))),
					'date_start'      => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($post['date_start'] ?? '')) ? (string)$post['date_start'] : '',
					'date_end'        => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string)($post['date_end'] ?? '')) ? (string)$post['date_end'] : '',
					'sort_order'      => (int)($post['sort_order'] ?? 0),
					'status'          => 1
				]);
				$json['success'] = $this->language->get('text_rule_added');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteRule(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteRule((int)($this->request->post['rule_id'] ?? 0));
			$json['success'] = $this->language->get('text_rule_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function toggleRule(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->toggleRule((int)($this->request->post['rule_id'] ?? 0));
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			'buyxgety_cart_list'    => ['catalog/view/checkout/cart_list/after', 'extension/buyxgety/event/buyxgety.cartList'],
			'buyxgety_product_view' => ['catalog/view/product/product/after', 'extension/buyxgety/event/buyxgety.productView']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'BuyXGetY Cart & Product Display',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_buyxgety', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

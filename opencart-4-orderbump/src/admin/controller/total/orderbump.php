<?php
namespace Opencart\Admin\Controller\Extension\Orderbump\Total;
/**
 * OrderBump: admin offer builder, promotional discounts, cart thresholds, and conversion tracker.
 */
class Orderbump extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/orderbump/total/orderbump';

	private array $defaults = [
		'total_orderbump_status'     => 0,
		'total_orderbump_sort_order' => 5,
		'total_orderbump_max_show'   => 2
	];

	private function model(): object {
		$this->load->model($this->route);
		return $this->model_extension_orderbump_total_orderbump;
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
		$data['add_offer'] = html_entity_decode($this->url->link($this->route . '.addOffer', $token), ENT_QUOTES, 'UTF-8');
		$data['delete_offer'] = html_entity_decode($this->url->link($this->route . '.deleteOffer', $token), ENT_QUOTES, 'UTF-8');
		$data['toggle_offer'] = html_entity_decode($this->url->link($this->route . '.toggleOffer', $token), ENT_QUOTES, 'UTF-8');
		$data['product_autocomplete'] = html_entity_decode($this->url->link('catalog/product.autocomplete', $token), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=total');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('total_orderbump');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$this->load->model('catalog/product');
		$data['offers'] = [];
		foreach ($this->model()->getOffers() as $row) {
			$prod = $this->model_catalog_product->getProduct((int)$row['product_id']);
			$impr = (int)$row['impressions'];
			$adds = (int)$row['adds'];
			$data['offers'][] = [
				'offer_id'      => (int)$row['offer_id'],
				'title'         => $row['title'],
				'badge_text'    => $row['badge_text'],
				'product_name'  => $prod ? $prod['name'] : ('Product #' . (int)$row['product_id']),
				'discount_type' => $row['discount_type'],
				'discount_val'  => (float)$row['discount_val'],
				'min_subtotal'  => (float)$row['min_subtotal'],
				'impressions'   => $impr,
				'adds'          => $adds,
				'ctr'           => $impr > 0 ? round(($adds / $impr) * 100, 1) : 0.0,
				'orders'        => (int)$row['orders_count'],
				'status'        => (int)$row['status']
			];
		}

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
			$this->model_setting_setting->editSetting('total_orderbump', [
				'total_orderbump_status'     => (int)!empty($post['total_orderbump_status']),
				'total_orderbump_sort_order' => (int)($post['total_orderbump_sort_order'] ?? 5),
				'total_orderbump_max_show'   => max(1, min(5, (int)($post['total_orderbump_max_show'] ?? 2)))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function addOffer(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$product_id = (int)($post['product_id'] ?? 0);
			$title = trim(html_entity_decode((string)($post['title'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$dtype = in_array(($post['discount_type'] ?? 'P'), ['N', 'P', 'F'], true) ? (string)$post['discount_type'] : 'P';
			$dval = max(0, (float)($post['discount_val'] ?? 0));

			if (!$product_id) {
				$json['error'] = $this->language->get('error_product');
			} elseif ($title === '') {
				$json['error'] = $this->language->get('error_title');
			} else {
				$this->model()->addOffer([
					'product_id'    => $product_id,
					'title'         => $title,
					'badge_text'    => trim(html_entity_decode((string)($post['badge_text'] ?? 'One-Time Add-On'), ENT_QUOTES, 'UTF-8')),
					'pitch'         => trim(html_entity_decode((string)($post['pitch'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'discount_type' => $dtype,
					'discount_val'  => $dval,
					'min_subtotal'  => max(0, (float)($post['min_subtotal'] ?? 0)),
					'sort_order'    => (int)($post['sort_order'] ?? 0)
				]);
				$json['success'] = $this->language->get('text_offer_added');
			}
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteOffer(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteOffer((int)($this->request->post['offer_id'] ?? 0));
			$json['success'] = $this->language->get('text_offer_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function toggleOffer(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->toggleOffer((int)($this->request->post['offer_id'] ?? 0));
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			'orderbump_checkout'  => ['catalog/view/checkout/checkout/after', 'extension/orderbump/checkout/orderbump.checkout'],
			'orderbump_add_order' => ['catalog/model/checkout/order.addOrder/after', 'extension/orderbump/checkout/orderbump.addOrder'],
			'orderbump_success'   => ['catalog/controller/checkout/success/before', 'extension/orderbump/checkout/orderbump.success']
		];
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'OrderBump Checkout Offer',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 10
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('total_orderbump', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

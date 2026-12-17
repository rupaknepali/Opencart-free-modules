<?php
namespace Opencart\Admin\Controller\Extension\Catalogmode\Module;
/**
 * CatalogMode: switch storefront into a showcase catalog (hide prices, hide Add to Cart,
 * block cart/checkout endpoints, and display custom inquiry CTAs).
 */
class Catalogmode extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/catalogmode/module/catalogmode';

	private array $defaults = [
		'module_catalogmode_status'          => 0,
		'module_catalogmode_guests_only'     => 0,
		'module_catalogmode_hide_prices'     => 1,
		'module_catalogmode_hide_cart'       => 1,
		'module_catalogmode_block_checkout'  => 1,
		'module_catalogmode_customer_groups' => [],
		'module_catalogmode_button_text'     => 'Contact Us to Order',
		'module_catalogmode_button_url'      => 'index.php?route=information/contact',
		'module_catalogmode_notice'          => 'Store is currently in Catalog Showcase Mode — online ordering is paused.'
	];

	public function index(): void {
		$this->load->language($this->route);
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_catalogmode');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['module_catalogmode_customer_groups'] = array_map('intval', (array)$data['module_catalogmode_customer_groups']);

		$this->load->model('customer/customer_group');
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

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
			$this->model_setting_setting->editSetting('module_catalogmode', [
				'module_catalogmode_status'          => (int)!empty($post['module_catalogmode_status']),
				'module_catalogmode_guests_only'     => (int)!empty($post['module_catalogmode_guests_only']),
				'module_catalogmode_hide_prices'     => (int)!empty($post['module_catalogmode_hide_prices']),
				'module_catalogmode_hide_cart'       => (int)!empty($post['module_catalogmode_hide_cart']),
				'module_catalogmode_block_checkout'  => (int)!empty($post['module_catalogmode_block_checkout']),
				'module_catalogmode_customer_groups' => array_values(array_unique(array_map('intval', (array)($post['module_catalogmode_customer_groups'] ?? [])))),
				'module_catalogmode_button_text'     => trim(html_entity_decode((string)($post['module_catalogmode_button_text'] ?? 'Contact Us to Order'), ENT_QUOTES, 'UTF-8')),
				'module_catalogmode_button_url'      => trim(html_entity_decode((string)($post['module_catalogmode_button_url'] ?? 'index.php?route=information/contact'), ENT_QUOTES, 'UTF-8')),
				'module_catalogmode_notice'          => trim(html_entity_decode((string)($post['module_catalogmode_notice'] ?? ''), ENT_QUOTES, 'UTF-8'))
			]);
			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function events(): array {
		return [
			'catalogmode_header'   => ['catalog/view/common/header/after', 'extension/catalogmode/event/catalogmode.header'],
			'catalogmode_product'  => ['catalog/view/product/product/after', 'extension/catalogmode/event/catalogmode.product'],
			'catalogmode_cart_add' => ['catalog/controller/checkout/cart.add/before', 'extension/catalogmode/event/catalogmode.blockCart'],
			'catalogmode_checkout' => ['catalog/controller/checkout/checkout/before', 'extension/catalogmode/event/catalogmode.blockCheckout']
		];
	}

	public function install(): void {
		$this->load->model('setting/event');
		foreach ($this->events() as $code => [$trigger, $action]) {
			$this->model_setting_event->deleteEventByCode($code);
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'CatalogMode Showcase & Price/Cart Rules',
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 5
			]);
		}
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_catalogmode', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		foreach (array_keys($this->events()) as $code) {
			$this->model_setting_event->deleteEventByCode($code);
		}
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\Saveforlater\Module;
/**
 * SaveForLater Admin Controller.
 */
class Saveforlater extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/saveforlater/module/saveforlater';

	private array $defaults = [
		'module_saveforlater_status'     => 0,
		'module_saveforlater_heading'    => 'Saved for Later',
		'module_saveforlater_guests'     => 1,
		'module_saveforlater_max_items'  => 20
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_saveforlater_module_saveforlater;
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
		$data['delete_url'] = $this->url->link($this->route . '.deleteItem', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_saveforlater');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		$data['summary'] = $this->model()->getSummary();
		$data['items'] = $this->model()->getItems(100);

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
			$this->model_setting_setting->editSetting('module_saveforlater', [
				'module_saveforlater_status'    => (int)!empty($post['module_saveforlater_status']),
				'module_saveforlater_heading'   => trim(html_entity_decode((string)($post['module_saveforlater_heading'] ?? 'Saved for Later'), ENT_QUOTES, 'UTF-8')),
				'module_saveforlater_guests'    => (int)!empty($post['module_saveforlater_guests']),
				'module_saveforlater_max_items' => max(1, (int)($post['module_saveforlater_max_items'] ?? 20))
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteItem(): void {
		$this->load->language($this->route);
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$this->model()->deleteItem((int)($this->request->post['saved_id'] ?? 0));
			$json['success'] = $this->language->get('text_deleted');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('saveforlater_cart');
		$this->model_setting_event->addEvent([
			'code'        => 'saveforlater_cart',
			'description' => 'SaveForLater Cart Shelf Injection',
			'trigger'     => 'catalog/view/checkout/cart_list/after',
			'action'      => 'extension/saveforlater/module/saveforlater.cartList',
			'status'      => 1,
			'sort_order'  => 5
		]);
		$this->load->model('setting/setting');
		$this->model_setting_setting->editSetting('module_saveforlater', $this->defaults);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('saveforlater_cart');
	}
}

<?php
namespace Opencart\Admin\Controller\Extension\Quickorder\Module;
/**
 * Quick Order Form: a store front page where customers type or paste product codes and quantities and add
 * them all to the cart at once.
 */
class Quickorder extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/quickorder/module/quickorder';

	public const FIELDS = ['MODEL', 'SKU', 'EAN', 'UPC', 'MPN'];

	private array $defaults = [
		'module_quickorder_status'  => 0,
		'module_quickorder_login'   => 0,
		'module_quickorder_groups'  => [],
		'module_quickorder_fields'  => ['MODEL', 'SKU'],
		'module_quickorder_rows'    => 5,
		'module_quickorder_account' => 1
	];

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_quickorder');

		$data = [];

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$data['fields'] = self::FIELDS;

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		// The page address, to put in a menu or an information page.
		$data['page_url'] = HTTP_CATALOG . 'index.php?route=extension/quickorder/module/quickorder';

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$fields = array_values(array_intersect(self::FIELDS, (array)($post['module_quickorder_fields'] ?? [])));

		if (!$fields) {
			$json['error']['fields'] = $this->language->get('error_fields');
		}

		$rows = (int)($post['module_quickorder_rows'] ?? 0);

		if ($rows < 1 || $rows > 50) {
			$json['error']['rows'] = $this->language->get('error_rows');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_quickorder', [
				'module_quickorder_status'  => (int)!empty($post['module_quickorder_status']),
				'module_quickorder_login'   => (int)!empty($post['module_quickorder_login']),
				'module_quickorder_groups'  => array_values(array_map('intval', (array)($post['module_quickorder_groups'] ?? []))),
				'module_quickorder_fields'  => $fields,
				'module_quickorder_rows'    => $rows,
				'module_quickorder_account' => (int)!empty($post['module_quickorder_account'])
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('quickorder_account');
		$this->model_setting_event->addEvent(['code' => 'quickorder_account', 'description' => 'Quick Order Form: link on the My Account page', 'trigger' => 'catalog/view/account/account/after', 'action' => 'extension/quickorder/module/quickorder.account', 'status' => 1, 'sort_order' => 0]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('quickorder_account');
	}
}

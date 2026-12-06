<?php
namespace Opencart\Admin\Controller\Extension\Moresort\Module;
/**
 * More Sort Options: Best Sellers, Newest and Most Reviewed in the storefront "Sort By" list.
 */
class Moresort extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/moresort/module/moresort';

	private array $defaults = [
		'module_moresort_status'  => 0,
		'module_moresort_sales'   => 1,
		'module_moresort_newest'  => 1,
		'module_moresort_reviews' => 1,
		'module_moresort_days'    => 0,
		'module_moresort_default' => ''
	];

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

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('module_moresort');

		foreach ($this->defaults as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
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
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$days = (int)($this->request->post['module_moresort_days'] ?? 0);

		if ($days < 0 || $days > 3650) {
			$json['error']['days'] = $this->language->get('error_days');
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$post = [];

			foreach (['status', 'sales', 'newest', 'reviews'] as $key) {
				$post['module_moresort_' . $key] = (int)!empty($this->request->post['module_moresort_' . $key]);
			}

			$post['module_moresort_days'] = $days;

			$default = (string)($this->request->post['module_moresort_default'] ?? '');

			$post['module_moresort_default'] = in_array($default, ['sales', 'newest', 'reviews']) ? $default : '';

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_moresort', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->addStartup([
			'code'        => 'moresort',
			'description' => 'More Sort Options: custom product sort orders',
			'action'      => 'catalog/extension/moresort/startup/moresort',
			'status'      => 1,
			'sort_order'  => 0
		]);

		$this->load->model('setting/event');

		foreach (['product/category', 'product/search', 'product/manufacturer_info'] as $view) {
			$this->model_setting_event->addEvent([
				'code'        => 'moresort',
				'description' => 'More Sort Options: add choices to the Sort By list',
				'trigger'     => 'catalog/view/' . $view . '/before',
				'action'      => 'extension/moresort/startup/moresort.sorts',
				'status'      => 1,
				'sort_order'  => 0
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('moresort');

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('moresort');
	}
}

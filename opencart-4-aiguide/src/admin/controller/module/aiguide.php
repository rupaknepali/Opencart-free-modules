<?php
namespace Opencart\Admin\Controller\Extension\Aiguide\Module;
/**
 * Admin Controller for AIGuide: settings & bulk category buying guide generator.
 */
class Aiguide extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/aiguide/module/aiguide';

	private array $defaults = [
		'module_aiguide_status'   => 0,
		'module_aiguide_mode'     => 'local',
		'module_aiguide_api_key'  => '',
		'module_aiguide_show_faq' => 1
	];

	private function model(): \Opencart\System\Engine\Proxy {
		$this->load->model($this->route);
		return $this->model_extension_aiguide_module_aiguide;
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
		$data['generate_url'] = str_replace('&amp;', '&', $this->url->link($this->route . '.generate', $token));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$this->load->model('setting/setting');
		$saved = $this->model_setting_setting->getSetting('module_aiguide');
		foreach ($this->defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}
		$data['has_api_key'] = trim((string)$data['module_aiguide_api_key']) !== '';
		$data['module_aiguide_api_key'] = '';
		$data['guides'] = $this->model()->getGuides();
		$data['catalog_url'] = HTTP_CATALOG;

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
			$existing = $this->model_setting_setting->getSetting('module_aiguide');
			$postedKey = trim(html_entity_decode((string)($post['module_aiguide_api_key'] ?? ''), ENT_QUOTES, 'UTF-8'));
			$apiKey = $postedKey !== '' ? $postedKey : (string)($existing['module_aiguide_api_key'] ?? '');
			$mode = (string)($post['module_aiguide_mode'] ?? 'local');
			if (!in_array($mode, ['local', 'openai', 'gemini'], true)) {
				$mode = 'local';
			}
			$this->model_setting_setting->editSetting('module_aiguide', [
				'module_aiguide_status'   => (int)!empty($post['module_aiguide_status']),
				'module_aiguide_mode'     => $mode,
				'module_aiguide_api_key'  => $apiKey,
				'module_aiguide_show_faq' => (int)!empty($post['module_aiguide_show_faq'])
			]);
			$json['success'] = $this->language->get('text_success');
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function generate(): void {
		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = 'Permission denied.';
		} else {
			$cnt = $this->model()->generateAllGuides();
			$json['success'] = "Generated/updated buying guides for {$cnt} active categories.";
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiguide_category_inject');
		$this->model_setting_event->addEvent([
			'code' => 'aiguide_category_inject', 'description' => 'Inject AI Buying Guide & Spec Advisor on category pages',
			'trigger' => 'catalog/view/product/category/after', 'action' => $this->route . '.injectCategoryGuide',
			'status' => 1, 'sort_order' => 2
		]);
		$this->model()->generateAllGuides();
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('aiguide_category_inject');
	}
}

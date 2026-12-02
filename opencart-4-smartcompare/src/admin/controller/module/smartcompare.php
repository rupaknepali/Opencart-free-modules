<?php
namespace Opencart\Admin\Controller\Extension\Smartcompare\Module;
/**
 * Smart Compare: settings page.
 */
class Smartcompare extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/smartcompare/module/smartcompare';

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

		$defaults = [
			'status'       => 0,
			'tray'         => 1,
			'position'     => 'left',
			'differences'  => 1,
			'highlight'    => 1,
			'default_view' => 'all'
		];

		// Config::get() returns '' for settings that were never saved, so read what is actually stored.
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_smartcompare');

		foreach ($defaults as $key => $value) {
			$data['module_smartcompare_' . $key] = array_key_exists('module_smartcompare_' . $key, $saved) ? $saved['module_smartcompare_' . $key] : $value;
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
		}

		if (!$json) {
			$post = [
				'module_smartcompare_status'       => (int)!empty($this->request->post['module_smartcompare_status']),
				'module_smartcompare_tray'         => (int)!empty($this->request->post['module_smartcompare_tray']),
				'module_smartcompare_position'     => ($this->request->post['module_smartcompare_position'] ?? '') == 'right' ? 'right' : 'left',
				'module_smartcompare_differences'  => (int)!empty($this->request->post['module_smartcompare_differences']),
				'module_smartcompare_highlight'    => (int)!empty($this->request->post['module_smartcompare_highlight']),
				'module_smartcompare_default_view' => ($this->request->post['module_smartcompare_default_view'] ?? '') == 'differences' ? 'differences' : 'all'
			];

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_smartcompare', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		foreach ($this->events() as [$code, $trigger, $action, $description]) {
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'Smart Compare: ' . $description,
				'trigger'     => $trigger,
				'action'      => $action,
				'status'      => 1,
				'sort_order'  => 0
			]);
		}
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		foreach ($this->events() as $event) {
			$this->model_setting_event->deleteEventByCode($event[0]);
		}
	}

	private function events(): array {
		return [
			['smartcompare_tray', 'catalog/view/common/footer/after', 'extension/smartcompare/module/smartcompare.footer', 'floating compare tray'],
			['smartcompare_page', 'catalog/view/product/compare/after', 'extension/smartcompare/module/smartcompare.comparePage', 'differences toolbar on the comparison page']
		];
	}
}

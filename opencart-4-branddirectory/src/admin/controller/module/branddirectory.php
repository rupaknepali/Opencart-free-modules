<?php
namespace Opencart\Admin\Controller\Extension\Branddirectory\Module;
/**
 * BrandDirectory: multi-instance Shop by Brand carousel/grid module + A-Z Directory page.
 */
class Branddirectory extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/branddirectory/module/branddirectory';

	public function index(): void {
		$this->load->language($this->route);
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$module_id = (int)($this->request->get['module_id'] ?? 0);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . ($module_id ? '&module_id=' . $module_id : ''))]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token . ($module_id ? '&module_id=' . $module_id : ''));
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['directory_url'] = HTTP_CATALOG . 'index.php?route=extension/branddirectory/module/branddirectory.directory';

		$defaults = [
			'name'         => 'Shop by Brand',
			'title'        => 'Shop by Brand',
			'layout_mode'  => 'slider',
			'show_counts'  => 1,
			'show_az_link' => 1,
			'width'        => 140,
			'height'       => 80,
			'limit'        => 24,
			'status'       => 1
		];

		$module_info = [];
		if ($module_id) {
			$this->load->model('setting/module');
			$module_info = $this->model_setting_module->getModule($module_id);
		}

		foreach ($defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $module_info) ? $module_info[$k] : $v;
		}
		$data['module_id'] = $module_id;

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
		} else {
			$post = $this->request->post;
			$name = trim(html_entity_decode((string)($post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));
			if (oc_strlen($name) < 2 || oc_strlen($name) > 64) {
				$json['error']['name'] = $this->language->get('error_name');
			}

			if (!$json) {
				$payload = [
					'name'         => $name,
					'title'        => trim(html_entity_decode((string)($post['title'] ?? 'Shop by Brand'), ENT_QUOTES, 'UTF-8')),
					'layout_mode'  => ($post['layout_mode'] ?? 'slider') === 'grid' ? 'grid' : 'slider',
					'show_counts'  => (int)!empty($post['show_counts']),
					'show_az_link' => (int)!empty($post['show_az_link']),
					'width'        => max(40, min(400, (int)($post['width'] ?? 140))),
					'height'       => max(40, min(400, (int)($post['height'] ?? 80))),
					'limit'        => max(1, min(200, (int)($post['limit'] ?? 24))),
					'status'       => (int)!empty($post['status'])
				];

				$this->load->model('setting/module');
				$module_id = (int)($this->request->get['module_id'] ?? ($post['module_id'] ?? 0));
				if (!$module_id) {
					$json['module_id'] = $this->model_setting_module->addModule('branddirectory.branddirectory', $payload);
				} else {
					$this->model_setting_module->editModule($module_id, $payload);
				}
				$json['success'] = $this->language->get('text_success');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

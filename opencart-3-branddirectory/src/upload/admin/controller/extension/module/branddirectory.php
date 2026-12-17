<?php
class ControllerExtensionModuleBranddirectory extends Controller {
	private $error = array();

	public function index(): void {
		$this->load->language('extension/module/branddirectory');
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));
		$this->load->model('setting/module');

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$post = $this->request->post;
			$payload = array(
				'name'         => trim(html_entity_decode((string)($post['name'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'title'        => trim(html_entity_decode((string)($post['title'] ?? 'Shop by Brand'), ENT_QUOTES, 'UTF-8')),
				'layout_mode'  => ($post['layout_mode'] ?? 'slider') === 'grid' ? 'grid' : 'slider',
				'show_counts'  => (int)!empty($post['show_counts']),
				'show_az_link' => (int)!empty($post['show_az_link']),
				'width'        => max(40, min(400, (int)($post['width'] ?? 140))),
				'height'       => max(40, min(400, (int)($post['height'] ?? 80))),
				'limit'        => max(1, min(200, (int)($post['limit'] ?? 24))),
				'status'       => (int)!empty($post['status'])
			);
			if (!isset($this->request->get['module_id'])) {
				$this->model_setting_module->addModule('branddirectory', $payload);
			} else {
				$this->model_setting_module->editModule((int)$this->request->get['module_id'], $payload);
			}
			$this->session->data['success'] = $this->language->get('text_success');
			$this->response->redirect($this->url->link('marketplace/extension', $token . '&type=module', true));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['error_name'] = $this->error['name'] ?? '';
		$module_id = (int)($this->request->get['module_id'] ?? 0);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/branddirectory', $token . ($module_id ? '&module_id=' . $module_id : ''), true))
		);

		$data['action'] = $this->url->link('extension/module/branddirectory', $token . ($module_id ? '&module_id=' . $module_id : ''), true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['directory_url'] = HTTP_CATALOG . 'index.php?route=extension/module/branddirectory/directory';

		$module_info = $module_id ? $this->model_setting_module->getModule($module_id) : array();
		$defaults = array('name' => 'Shop by Brand', 'title' => 'Shop by Brand', 'layout_mode' => 'slider', 'show_counts' => 1, 'show_az_link' => 1, 'width' => 140, 'height' => 80, 'limit' => 24, 'status' => 1);
		foreach ($defaults as $k => $v) {
			$data[$k] = array_key_exists($k, $this->request->post) ? $this->request->post[$k] : (array_key_exists($k, $module_info) ? $module_info[$k] : $v);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/branddirectory', array_merge($this->language->all(), $data)));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/branddirectory')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}
		$name = trim((string)($this->request->post['name'] ?? ''));
		if (utf8_strlen($name) < 2 || utf8_strlen($name) > 64) {
			$this->error['name'] = $this->language->get('error_name');
		}
		return !$this->error;
	}
}

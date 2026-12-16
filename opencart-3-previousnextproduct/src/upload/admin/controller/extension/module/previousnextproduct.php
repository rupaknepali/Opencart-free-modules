<?php
/**
 * PreviousNextProduct for OpenCart 3.0.5.1: admin settings and event registration.
 */
class ControllerExtensionModulePreviousnextproduct extends Controller {
	private $error = array();
	private $route = 'extension/module/previousnextproduct';

	private function defaults(): array {
		return array(
			'module_previousnextproduct_status'       => 0,
			'module_previousnextproduct_position'     => 'above_title',
			'module_previousnextproduct_sort_by'      => 'default',
			'module_previousnextproduct_sort_order'   => 'ASC',
			'module_previousnextproduct_use_filter'   => 1,
			'module_previousnextproduct_tooltip'      => 1,
			'module_previousnextproduct_show_image'   => 1,
			'module_previousnextproduct_image_width'  => 70,
			'module_previousnextproduct_image_height' => 70,
			'module_previousnextproduct_skin'         => 'modern',
			'module_previousnextproduct_custom_css'   => ''
		);
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->document->setTitle(strip_tags($this->language->get('heading_title')));
		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$positions = array('above_title', 'below_cart', 'above_tabs', 'floating');
			$sorts = array('default', 'name', 'price', 'rating', 'model');
			$skins = array('classic', 'modern', 'minimal');

			$this->model_setting_setting->editSetting('module_previousnextproduct', array(
				'module_previousnextproduct_status'       => (int)!empty($post['module_previousnextproduct_status']),
				'module_previousnextproduct_position'     => in_array($post['module_previousnextproduct_position'] ?? '', $positions, true) ? $post['module_previousnextproduct_position'] : 'above_title',
				'module_previousnextproduct_sort_by'      => in_array($post['module_previousnextproduct_sort_by'] ?? '', $sorts, true) ? $post['module_previousnextproduct_sort_by'] : 'default',
				'module_previousnextproduct_sort_order'   => ($post['module_previousnextproduct_sort_order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC',
				'module_previousnextproduct_use_filter'   => (int)!empty($post['module_previousnextproduct_use_filter']),
				'module_previousnextproduct_tooltip'      => (int)!empty($post['module_previousnextproduct_tooltip']),
				'module_previousnextproduct_show_image'   => (int)!empty($post['module_previousnextproduct_show_image']),
				'module_previousnextproduct_image_width'  => max(30, min(200, (int)($post['module_previousnextproduct_image_width'] ?? 70))),
				'module_previousnextproduct_image_height' => max(30, min(200, (int)($post['module_previousnextproduct_image_height'] ?? 70))),
				'module_previousnextproduct_skin'         => in_array($post['module_previousnextproduct_skin'] ?? '', $skins, true) ? $post['module_previousnextproduct_skin'] : 'modern',
				'module_previousnextproduct_custom_css'   => trim(html_entity_decode((string)($post['module_previousnextproduct_custom_css'] ?? ''), ENT_QUOTES, 'UTF-8'))
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data['error_warning'] = $this->error['warning'] ?? '';

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		$data['action'] = $this->url->link($this->route, $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$saved = $this->model_setting_setting->getSetting('module_previousnextproduct');

		foreach ($this->defaults() as $key => $value) {
			if (isset($this->request->post[$key])) {
				$data[$key] = $this->request->post[$key];
			} elseif (array_key_exists($key, $saved)) {
				$data[$key] = $saved[$key];
			} else {
				$data[$key] = $value;
			}
		}

		$data['positions'] = array(
			'above_title' => $this->language->get('text_pos_above_title'),
			'below_cart'  => $this->language->get('text_pos_below_cart'),
			'above_tabs'  => $this->language->get('text_pos_above_tabs'),
			'floating'    => $this->language->get('text_pos_floating')
		);

		$data['sort_options'] = array(
			'default' => $this->language->get('text_sort_default'),
			'name'    => $this->language->get('text_sort_name'),
			'price'   => $this->language->get('text_sort_price'),
			'rating'  => $this->language->get('text_sort_rating'),
			'model'   => $this->language->get('text_sort_model')
		);

		$data['skins'] = array(
			'classic' => $this->language->get('text_skin_classic'),
			'modern'  => $this->language->get('text_skin_modern'),
			'minimal' => $this->language->get('text_skin_minimal')
		);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('previousnextproduct_view');
		$this->model_setting_event->addEvent('previousnextproduct_view', 'catalog/view/product/product/after', $this->route . '/render');
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('previousnextproduct_view');
	}
}

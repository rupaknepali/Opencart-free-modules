<?php
/**
 * Shop the Look for OpenCart 3.0.x: an image with clickable product hotspots. Multi-instance layout module.
 */
class ControllerExtensionModuleShopthelook extends Controller {
	private $error = array();

	public function index() {
		$this->load->language('extension/module/shopthelook');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/module');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validate()) {
			$setting = array(
				'name'    => $this->request->post['name'],
				'title'   => isset($this->request->post['title']) ? $this->request->post['title'] : '',
				'image'   => $this->request->post['image'],
				'width'   => max(200, min(2400, (int)$this->request->post['width'])),
				'hotspot' => $this->hotspots(),
				'status'  => (int)!empty($this->request->post['status'])
			);

			if (!isset($this->request->get['module_id'])) {
				$this->model_setting_module->addModule('shopthelook', $setting);
			} else {
				$this->model_setting_module->editModule($this->request->get['module_id'], $setting);
			}

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$token = 'user_token=' . $this->session->data['user_token'];
		$module = isset($this->request->get['module_id']) ? '&module_id=' . (int)$this->request->get['module_id'] : '';

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/shopthelook', $token . $module, true))
		);

		$data['action'] = $this->url->link('extension/module/shopthelook', $token . $module, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		foreach (array('warning', 'name', 'image', 'hotspot') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		$module_info = array();

		if (isset($this->request->get['module_id']) && $this->request->server['REQUEST_METHOD'] != 'POST') {
			$module_info = $this->model_setting_module->getModule($this->request->get['module_id']);
		}

		$posted = $this->request->server['REQUEST_METHOD'] == 'POST';
		$source = $posted ? $this->request->post : $module_info;

		$data['name'] = isset($source['name']) ? $source['name'] : '';
		$data['title'] = isset($source['title']) ? $source['title'] : '';
		$data['image'] = isset($source['image']) ? $source['image'] : '';
		$data['width'] = isset($source['width']) ? $source['width'] : 1200;
		$data['status'] = isset($source['status']) ? $source['status'] : ($posted ? 0 : 1);

		$this->load->model('tool/image');

		$data['placeholder'] = $this->model_tool_image->resize('no_image.png', 100, 100);

		if ($data['image'] && is_file(DIR_IMAGE . html_entity_decode($data['image'], ENT_QUOTES, 'UTF-8'))) {
			$data['thumb'] = $this->model_tool_image->resize(html_entity_decode($data['image'], ENT_QUOTES, 'UTF-8'), 100, 100);
		} else {
			$data['thumb'] = $data['placeholder'];
		}

		// The hotspot editor shows the original image, so positions are stored as percentages of it.
		$data['image_base'] = HTTP_CATALOG . 'image/';

		$this->load->model('catalog/product');

		$data['hotspots'] = array();

		foreach (isset($source['hotspot']) ? (array)$source['hotspot'] : array() as $hotspot) {
			$product_info = $this->model_catalog_product->getProduct(isset($hotspot['product_id']) ? (int)$hotspot['product_id'] : 0);

			$data['hotspots'][] = array(
				'x'          => isset($hotspot['x']) ? (float)$hotspot['x'] : 50,
				'y'          => isset($hotspot['y']) ? (float)$hotspot['y'] : 50,
				'product_id' => $product_info ? (int)$product_info['product_id'] : 0,
				'name'       => $product_info ? html_entity_decode($product_info['name'], ENT_QUOTES, 'UTF-8') : ''
			);
		}

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/shopthelook', $data));
	}

	private function hotspots() {
		$hotspots = array();

		foreach (isset($this->request->post['hotspot']) ? (array)$this->request->post['hotspot'] : array() as $hotspot) {
			if (empty($hotspot['product_id'])) {
				continue;
			}

			$hotspots[] = array(
				'x'          => round(max(0, min(100, (float)(isset($hotspot['x']) ? $hotspot['x'] : 50))), 2),
				'y'          => round(max(0, min(100, (float)(isset($hotspot['y']) ? $hotspot['y'] : 50))), 2),
				'product_id' => (int)$hotspot['product_id']
			);
		}

		return $hotspots;
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/shopthelook')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		if (!isset($post['name']) || utf8_strlen($post['name']) < 3 || utf8_strlen($post['name']) > 64) {
			$this->error['name'] = $this->language->get('error_name');
		}

		if (empty($post['image']) || !is_file(DIR_IMAGE . html_entity_decode($post['image'], ENT_QUOTES, 'UTF-8'))) {
			$this->error['image'] = $this->language->get('error_image');
		}

		if (!$this->hotspots()) {
			$this->error['hotspot'] = $this->language->get('error_hotspot');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}
}

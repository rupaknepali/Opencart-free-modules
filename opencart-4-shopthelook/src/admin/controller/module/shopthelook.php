<?php
namespace Opencart\Admin\Controller\Extension\Shopthelook\Module;
/**
 * Shop the Look: an image with clickable product hotspots. Multi-instance layout module.
 */
class Shopthelook extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/shopthelook/module/shopthelook';

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];
		$module_id = (int)($this->request->get['module_id'] ?? 0);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . ($module_id ? '&module_id=' . $module_id : ''))]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$module_info = [];

		if ($module_id) {
			$this->load->model('setting/module');

			$module_info = $this->model_setting_module->getModule($module_id);
		}

		$data['name'] = $module_info['name'] ?? '';
		$data['title'] = $module_info['title'] ?? '';
		$data['image'] = $module_info['image'] ?? '';
		$data['width'] = $module_info['width'] ?? 1200;
		$data['status'] = $module_info['status'] ?? 1;
		$data['module_id'] = $module_id;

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

		$data['hotspots'] = [];

		foreach ((array)($module_info['hotspot'] ?? []) as $hotspot) {
			$product_info = $this->model_catalog_product->getProduct((int)($hotspot['product_id'] ?? 0));

			$data['hotspots'][] = [
				'x'          => (float)($hotspot['x'] ?? 50),
				'y'          => (float)($hotspot['y'] ?? 50),
				'product_id' => $product_info ? (int)$product_info['product_id'] : 0,
				'name'       => $product_info ? html_entity_decode($product_info['name'], ENT_QUOTES, 'UTF-8') : ''
			];
		}

		$data['user_token'] = $this->session->data['user_token'];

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

		$post = $this->request->post + ['module_id' => 0, 'name' => '', 'title' => '', 'image' => '', 'width' => 1200, 'status' => 0, 'hotspot' => []];

		if (!oc_validate_length($post['name'], 3, 64)) {
			$json['error']['name'] = $this->language->get('error_name');
		}

		if (!$post['image'] || !is_file(DIR_IMAGE . html_entity_decode($post['image'], ENT_QUOTES, 'UTF-8'))) {
			$json['error']['image'] = $this->language->get('error_image');
		}

		$hotspots = [];

		foreach ((array)$post['hotspot'] as $hotspot) {
			if (empty($hotspot['product_id'])) {
				continue;
			}

			$hotspots[] = [
				'x'          => round(max(0, min(100, (float)($hotspot['x'] ?? 50))), 2),
				'y'          => round(max(0, min(100, (float)($hotspot['y'] ?? 50))), 2),
				'product_id' => (int)$hotspot['product_id']
			];
		}

		if (!$hotspots) {
			$json['error']['hotspot'] = $this->language->get('error_hotspot');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$setting = [
				'name'    => $post['name'],
				'title'   => $post['title'],
				'image'   => $post['image'],
				'width'   => max(200, min(2400, (int)$post['width'])),
				'hotspot' => $hotspots,
				'status'  => (int)!empty($post['status'])
			];

			$this->load->model('setting/module');

			if (!$post['module_id']) {
				$json['module_id'] = $this->model_setting_module->addModule('shopthelook.shopthelook', $setting);
			} else {
				$this->model_setting_module->editModule((int)$post['module_id'], $setting);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}
}

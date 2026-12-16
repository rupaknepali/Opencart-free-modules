<?php
namespace Opencart\Admin\Controller\Extension\Previousnextproduct\Module;
/**
 * PreviousNextProduct: admin settings and event registration for OpenCart 4.
 */
class Previousnextproduct extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/previousnextproduct/module/previousnextproduct';

	private function defaults(): array {
		return [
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
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_previousnextproduct');
		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$data['positions'] = [
			'above_title' => $this->language->get('text_pos_above_title'),
			'below_cart'  => $this->language->get('text_pos_below_cart'),
			'above_tabs'  => $this->language->get('text_pos_above_tabs'),
			'floating'    => $this->language->get('text_pos_floating')
		];

		$data['sort_options'] = [
			'default' => $this->language->get('text_sort_default'),
			'name'    => $this->language->get('text_sort_name'),
			'price'   => $this->language->get('text_sort_price'),
			'rating'  => $this->language->get('text_sort_rating'),
			'model'   => $this->language->get('text_sort_model')
		];

		$data['skins'] = [
			'classic' => $this->language->get('text_skin_classic'),
			'modern'  => $this->language->get('text_skin_modern'),
			'minimal' => $this->language->get('text_skin_minimal')
		];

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
			$post = $this->request->post;
			$positions = ['above_title', 'below_cart', 'above_tabs', 'floating'];
			$sorts = ['default', 'name', 'price', 'rating', 'model'];
			$skins = ['classic', 'modern', 'minimal'];

			$position = in_array($post['module_previousnextproduct_position'] ?? '', $positions, true) ? $post['module_previousnextproduct_position'] : 'above_title';
			$sort_by = in_array($post['module_previousnextproduct_sort_by'] ?? '', $sorts, true) ? $post['module_previousnextproduct_sort_by'] : 'default';
			$sort_order = ($post['module_previousnextproduct_sort_order'] ?? 'ASC') === 'DESC' ? 'DESC' : 'ASC';
			$skin = in_array($post['module_previousnextproduct_skin'] ?? '', $skins, true) ? $post['module_previousnextproduct_skin'] : 'modern';

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_previousnextproduct', [
				'module_previousnextproduct_status'       => (int)!empty($post['module_previousnextproduct_status']),
				'module_previousnextproduct_position'     => $position,
				'module_previousnextproduct_sort_by'      => $sort_by,
				'module_previousnextproduct_sort_order'   => $sort_order,
				'module_previousnextproduct_use_filter'   => (int)!empty($post['module_previousnextproduct_use_filter']),
				'module_previousnextproduct_tooltip'      => (int)!empty($post['module_previousnextproduct_tooltip']),
				'module_previousnextproduct_show_image'   => (int)!empty($post['module_previousnextproduct_show_image']),
				'module_previousnextproduct_image_width'  => max(30, min(200, (int)($post['module_previousnextproduct_image_width'] ?? 70))),
				'module_previousnextproduct_image_height' => max(30, min(200, (int)($post['module_previousnextproduct_image_height'] ?? 70))),
				'module_previousnextproduct_skin'         => $skin,
				'module_previousnextproduct_custom_css'   => trim(html_entity_decode((string)($post['module_previousnextproduct_custom_css'] ?? ''), ENT_QUOTES, 'UTF-8'))
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('previousnextproduct_view');

		$this->model_setting_event->addEvent([
			'code'        => 'previousnextproduct_view',
			'description' => 'PreviousNextProduct: render Prev/Next navigation on product pages',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/previousnextproduct/module/previousnextproduct.render',
			'status'      => 1,
			'sort_order'  => 10
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('previousnextproduct_view');
	}
}

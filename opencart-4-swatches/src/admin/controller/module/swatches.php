<?php
namespace Opencart\Admin\Controller\Extension\Swatches\Module;
/**
 * Color & Image Swatches: settings page.
 */
class Swatches extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/swatches/module/swatches';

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
			'status'     => 0,
			'option'     => [],
			'colors'     => $this->language->get('text_default_colors'),
			'shape'      => 'circle',
			'size'       => 36,
			'label'      => 1,
			'image_swap' => 1
		];

		// Config::get() returns '' for settings that were never saved, so read what is actually stored.
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_swatches');

		foreach ($defaults as $key => $value) {
			$data['module_swatches_' . $key] = array_key_exists('module_swatches_' . $key, $saved) ? $saved['module_swatches_' . $key] : $value;
		}

		if (!is_array($data['module_swatches_option'])) {
			$data['module_swatches_option'] = [];
		}

		// Only select and radio options can become swatches: one value is picked from a list.
		$data['options'] = [];

		$query = $this->db->query("SELECT o.`option_id`, o.`type`, od.`name`, (SELECT COUNT(*) FROM `" . DB_PREFIX . "product_option` po WHERE po.`option_id` = o.`option_id`) AS products FROM `" . DB_PREFIX . "option` o LEFT JOIN `" . DB_PREFIX . "option_description` od ON (o.`option_id` = od.`option_id`) WHERE o.`type` IN ('select', 'radio') AND od.`language_id` = '" . (int)$this->config->get('config_language_id') . "' ORDER BY od.`name`");

		foreach ($query->rows as $row) {
			$data['options'][] = [
				'option_id' => (int)$row['option_id'],
				'name'      => $row['name'],
				'used'      => sprintf($this->language->get('text_used'), $row['type'], (int)$row['products'])
			];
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

		$colors = (string)($this->request->post['module_swatches_colors'] ?? '');

		if (!$json) {
			// Each line is "Name = #hex". Report the first line that is not.
			foreach (preg_split('/\r\n|\r|\n/', html_entity_decode($colors, ENT_QUOTES, 'UTF-8')) as $number => $line) {
				if (trim($line) !== '' && !preg_match('/^[^=]+=\s*#([0-9a-f]{3}|[0-9a-f]{6})\s*$/i', trim($line))) {
					$json['error']['colors'] = sprintf($this->language->get('error_colors'), $number + 1, trim($line));

					break;
				}
			}
		}

		if (!$json) {
			$size = (int)($this->request->post['module_swatches_size'] ?? 36);

			$post = [
				'module_swatches_status'     => (int)!empty($this->request->post['module_swatches_status']),
				'module_swatches_option'     => array_values(array_filter(array_map('intval', (array)($this->request->post['module_swatches_option'] ?? [])))),
				'module_swatches_colors'     => $colors,
				'module_swatches_shape'      => ($this->request->post['module_swatches_shape'] ?? '') == 'square' ? 'square' : 'circle',
				'module_swatches_size'       => max(20, min(80, $size)),
				'module_swatches_label'      => (int)!empty($this->request->post['module_swatches_label']),
				'module_swatches_image_swap' => (int)!empty($this->request->post['module_swatches_image_swap'])
			];

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_swatches', $post);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->addEvent([
			'code'        => 'swatches',
			'description' => 'Color & Image Swatches: swatches on product pages',
			'trigger'     => 'catalog/view/product/product/after',
			'action'      => 'extension/swatches/module/swatches.product',
			'status'      => 1,
			'sort_order'  => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('swatches');
	}
}

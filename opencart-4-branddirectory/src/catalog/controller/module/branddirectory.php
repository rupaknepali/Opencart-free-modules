<?php
namespace Opencart\Catalog\Controller\Extension\Branddirectory\Module;

class Branddirectory extends \Opencart\System\Engine\Controller {
	private function fetchBrands(int $limit = 0): array {
		$sql = "SELECT m.`manufacturer_id`, m.`name`, m.`image`, COUNT(DISTINCT p.`product_id`) AS product_count
			FROM `" . DB_PREFIX . "manufacturer` m
			LEFT JOIN `" . DB_PREFIX . "manufacturer_to_store` m2s ON (m.`manufacturer_id` = m2s.`manufacturer_id`)
			LEFT JOIN `" . DB_PREFIX . "product` p ON (p.`manufacturer_id` = m.`manufacturer_id` AND p.`status` = 1)
			WHERE m2s.`store_id` = '" . (int)$this->config->get('config_store_id') . "'
			GROUP BY m.`manufacturer_id`, m.`name`, m.`image`
			ORDER BY m.`name` ASC";
		if ($limit > 0) {
			$sql .= " LIMIT " . $limit;
		}
		return $this->db->query($sql)->rows;
	}

	public function index(array $setting = []): string {
		if (empty($setting['status'])) {
			return '';
		}
		$this->load->language('extension/branddirectory/module/branddirectory');
		$this->load->model('tool/image');

		$w = max(40, (int)($setting['width'] ?? 140));
		$h = max(40, (int)($setting['height'] ?? 80));
		$limit = max(1, (int)($setting['limit'] ?? 24));
		$lang = 'language=' . $this->config->get('config_language');

		$brands = [];
		foreach ($this->fetchBrands($limit) as $row) {
			$brands[] = [
				'name'          => $row['name'],
				'initial'       => mb_strtoupper(mb_substr(trim((string)$row['name']), 0, 1)),
				'product_count' => (int)$row['product_count'],
				'thumb'         => ($row['image'] && is_file(DIR_IMAGE . $row['image'])) ? $this->model_tool_image->resize($row['image'], $w, $h) : '',
				'href'          => $this->url->link('product/manufacturer.info', $lang . '&manufacturer_id=' . (int)$row['manufacturer_id'])
			];
		}

		if (!$brands) {
			return '';
		}

		$data = [
			'title'        => (string)($setting['title'] ?? 'Shop by Brand'),
			'layout_mode'  => ($setting['layout_mode'] ?? 'slider') === 'grid' ? 'grid' : 'slider',
			'show_counts'  => !empty($setting['show_counts']),
			'show_az_link' => !empty($setting['show_az_link']),
			'directory'    => $this->url->link('extension/branddirectory/module/branddirectory.directory', $lang),
			'brands'       => $brands
		];

		return $this->load->view('extension/branddirectory/module/branddirectory', $data);
	}

	public function directory(): void {
		$this->load->language('extension/branddirectory/module/branddirectory');
		$this->load->model('tool/image');
		$this->document->setTitle($this->language->get('heading_directory'));

		$lang = 'language=' . $this->config->get('config_language');
		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/home', $lang)],
			['text' => $this->language->get('heading_directory'), 'href' => $this->url->link('extension/branddirectory/module/branddirectory.directory', $lang)]
		];

		$groups = [];
		foreach ($this->fetchBrands(0) as $row) {
			$name = trim((string)$row['name']);
			if ($name === '') {
				continue;
			}
			$first = mb_strtoupper(mb_substr($name, 0, 1));
			$letter = preg_match('/^[A-Z]$/', $first) ? $first : '#';
			$groups[$letter][] = [
				'name'          => $name,
				'initial'       => $first,
				'product_count' => (int)$row['product_count'],
				'thumb'         => ($row['image'] && is_file(DIR_IMAGE . $row['image'])) ? $this->model_tool_image->resize($row['image'], 120, 70) : '',
				'href'          => $this->url->link('product/manufacturer.info', $lang . '&manufacturer_id=' . (int)$row['manufacturer_id'])
			];
		}

		ksort($groups);
		$letters = array_merge(['#'], range('A', 'Z'));

		$data['letters'] = $letters;
		$data['groups'] = $groups;
		$data['heading_directory'] = $this->language->get('heading_directory');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['column_right'] = $this->load->controller('common/column_right');
		$data['content_top'] = $this->load->controller('common/content_top');
		$data['content_bottom'] = $this->load->controller('common/content_bottom');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/branddirectory/module/branddirectory_page', $data));
	}
}

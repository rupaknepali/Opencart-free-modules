<?php
namespace Opencart\Admin\Controller\Extension\Excelport\Module;
/**
 * ExcelPort: export all OpenCart product data into a multi-sheet .xlsx Excel workbook,
 * edit it, preview changes with dry-run validation, and import back transactionally.
 */
class Excelport extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/excelport/module/excelport';

	private function defaults(): array {
		return [
			'module_excelport_status'         => 0,
			'module_excelport_create_missing' => 1,
			'module_excelport_match_by_model' => 0
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read saved rows directly.
		$saved = $this->model_setting_setting->getSetting('module_excelport');
		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->load->model($this->route);
		$this->load->model('catalog/category');
		$this->load->model('catalog/manufacturer');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['export_url'] = $this->url->link($this->route . '.export', $token);
		$data['count_url'] = $this->url->link($this->route . '.count', $token, true);
		$data['preview_url'] = $this->url->link($this->route . '.preview', $token, true);
		$data['import_url'] = $this->url->link($this->route . '.import', $token, true);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$data += $this->setting();

		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name']);
		$data['manufacturers'] = $this->model_catalog_manufacturer->getManufacturers(['sort' => 'name']);
		$data['total_products'] = $this->model_extension_excelport_module_excelport->getTotalFilteredProducts([]);
		$data['zip_available'] = class_exists('ZipArchive');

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
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_excelport', [
				'module_excelport_status'         => (int)!empty($this->request->post['module_excelport_status']),
				'module_excelport_create_missing' => (int)!empty($this->request->post['module_excelport_create_missing']),
				'module_excelport_match_by_model' => (int)!empty($this->request->post['module_excelport_match_by_model'])
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function count(): void {
		$json = ['total' => 0];

		if ($this->user->hasPermission('access', $this->route) && $this->user->hasPermission('access', 'catalog/product')) {
			$this->load->model($this->route);
			$json['total'] = $this->model_extension_excelport_module_excelport->getTotalFilteredProducts($this->extractExportFilter());
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function export(): void {
		$this->load->language($this->route);

		if (!$this->user->hasPermission('access', $this->route) || !$this->user->hasPermission('access', 'catalog/product')) {
			$this->response->redirect($this->url->link('error/permission', 'user_token=' . $this->session->data['user_token']));

			return;
		}

		if (!class_exists('ZipArchive')) {
			$this->response->redirect($this->url->link($this->route, 'user_token=' . $this->session->data['user_token']));

			return;
		}

		@set_time_limit(0);

		$this->load->model($this->route);

		$in = $this->request->post + $this->request->get;
		$sheetsSelected = (array)($in['sheets'] ?? ['attributes', 'options', 'discounts', 'specials', 'images', 'rewards', 'seo_urls', 'reference']);

		$includeSheets = [];

		foreach (['attributes', 'options', 'discounts', 'specials', 'images', 'rewards', 'seo_urls', 'reference'] as $sheetKey) {
			$includeSheets[$sheetKey] = in_array($sheetKey, $sheetsSelected, true);
		}

		$export = $this->model_extension_excelport_module_excelport->buildExportSheets($this->extractExportFilter(), $includeSheets);

		$tmp = tempnam(sys_get_temp_dir(), 'excelport_');
		$xlsxFile = $tmp . '.xlsx';
		@unlink($tmp);

		try {
			$xlsx = new \Opencart\System\Library\Extension\Excelport\Xlsx();
			$xlsx->write($xlsxFile, $export['sheets']);

			$filename = 'excelport-products-' . date('Y-m-d-His') . '.xlsx';
			$binary = file_get_contents($xlsxFile);

			$this->response->addHeader('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
			$this->response->addHeader('Content-Disposition: attachment; filename="' . $filename . '"');
			$this->response->addHeader('Content-Length: ' . strlen((string)$binary));
			$this->response->addHeader('Cache-Control: no-store');
			$this->response->setOutput((string)$binary);
		} finally {
			if (is_file($xlsxFile)) {
				@unlink($xlsxFile);
			}
		}
	}

	public function preview(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route) || !$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!class_exists('ZipArchive')) {
			$json['error'] = $this->language->get('error_zip');
		} elseif (empty($this->request->files['file']['tmp_name']) || !is_uploaded_file($this->request->files['file']['tmp_name'])) {
			$json['error'] = $this->language->get('error_upload');
		} else {
			$file = $this->request->files['file'];
			$ext = strtolower(pathinfo((string)$file['name'], PATHINFO_EXTENSION));

			if ($ext !== 'xlsx') {
				$json['error'] = $this->language->get('error_extension');
			}
		}

		if (!$json) {
			$storageDir = $this->ensureStorageDir();
			$this->pruneOldFiles($storageDir);

			$token = bin2hex(random_bytes(16));
			$storedPath = $storageDir . $token . '.xlsx';

			if (!move_uploaded_file($this->request->files['file']['tmp_name'], $storedPath)) {
				$json['error'] = $this->language->get('error_upload');
			} else {
				try {
					$xlsx = new \Opencart\System\Library\Extension\Excelport\Xlsx();
					$sheets = $xlsx->read($storedPath);

					$this->load->model($this->route);

					$options = [
						'create_missing' => !empty($this->request->post['create_missing']),
						'match_by_model' => !empty($this->request->post['match_by_model'])
					];

					$preview = $this->model_extension_excelport_module_excelport->previewWorkbook($sheets, $options);
					$preview['token'] = $token;
					$preview['filename'] = basename((string)$this->request->files['file']['name']);

					$json = $preview;
				} catch (\Throwable $e) {
					@unlink($storedPath);
					$json['error'] = $e->getMessage();
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function import(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route) || !$this->user->hasPermission('modify', 'catalog/product')) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$token = preg_replace('/[^a-f0-9]/', '', (string)($this->request->post['token'] ?? ''));
			$storedPath = $this->ensureStorageDir() . $token . '.xlsx';

			if ($token === '' || !is_file($storedPath)) {
				$json['error'] = $this->language->get('error_token');
			} else {
				@set_time_limit(0);

				try {
					$xlsx = new \Opencart\System\Library\Extension\Excelport\Xlsx();
					$sheets = $xlsx->read($storedPath);

					$this->load->model($this->route);

					$options = [
						'create_missing' => !empty($this->request->post['create_missing']),
						'match_by_model' => !empty($this->request->post['match_by_model'])
					];

					$result = $this->model_extension_excelport_module_excelport->importWorkbook($sheets, $options);

					if (!empty($result['success'])) {
						@unlink($storedPath);
						$result['message'] = sprintf(
							$this->language->get('text_import_done'),
							$result['updated'],
							$result['created'],
							$result['skipped'],
							$result['touched']
						);
					}

					$json = $result;
				} catch (\Throwable $e) {
					$json['error'] = $e->getMessage();
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event: admin/view/common/column_left/before. Adds Catalog > ExcelPort menu link.
	 */
	public function menu(string &$route, array &$args): void {
		if (!$this->config->get('module_excelport_status') || !$this->user->hasPermission('access', $this->route)) {
			return;
		}

		$this->load->language($this->route);

		foreach ($args['menus'] as &$menu) {
			if ($menu['id'] === 'menu-catalog') {
				$menu['children'][] = [
					'name'     => $this->language->get('text_menu'),
					'href'     => $this->url->link($this->route, 'user_token=' . $this->session->data['user_token']),
					'children' => []
				];
			}
		}
	}

	/**
	 * Event: admin/view/catalog/product/after. Adds an ExcelPort button to Catalog > Products.
	 */
	public function button(string &$route, array &$args, string &$output): void {
		if (!$this->config->get('module_excelport_status') || !$this->user->hasPermission('access', $this->route)) {
			return;
		}

		$this->load->language($this->route);

		$href = $this->url->link($this->route, 'user_token=' . $this->session->data['user_token']);
		$btn = '<a href="' . $href . '" data-bs-toggle="tooltip" title="' . $this->language->get('button_excelport') . '" class="btn btn-success"><i class="fa-solid fa-file-excel"></i></a> ';

		$output = preg_replace('/(<a href="[^"]*"[^>]*title="[^"]*"[^>]*class="btn btn-primary"[^>]*><i class="fa-solid fa-plus"><\/i><\/a>)/', $btn . '$1', $output, 1);
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('excelport_menu');
		$this->model_setting_event->deleteEventByCode('excelport_button');

		$events = [
			['excelport_menu', 'admin/view/common/column_left/before', 'menu', 'Catalog > ExcelPort menu link'],
			['excelport_button', 'admin/view/catalog/product/after', 'button', 'ExcelPort shortcut button on Catalog > Products']
		];

		foreach ($events as [$code, $trigger, $method, $description]) {
			$this->model_setting_event->addEvent([
				'code'        => $code,
				'description' => 'ExcelPort: ' . $description,
				'trigger'     => $trigger,
				'action'      => $this->route . '.' . $method,
				'status'      => 1,
				'sort_order'  => 0
			]);
		}

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_excelport', [
			'module_excelport_status'         => 1,
			'module_excelport_create_missing' => 1,
			'module_excelport_match_by_model' => 0
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('excelport_menu');
		$this->model_setting_event->deleteEventByCode('excelport_button');
	}

	private function extractExportFilter(): array {
		$in = $this->request->post + $this->request->get;

		return [
			'filter_name'            => trim(html_entity_decode((string)($in['filter_name'] ?? ''), ENT_QUOTES, 'UTF-8')),
			'filter_model'           => trim(html_entity_decode((string)($in['filter_model'] ?? ''), ENT_QUOTES, 'UTF-8')),
			'filter_category_id'     => (int)($in['filter_category_id'] ?? 0),
			'filter_manufacturer_id' => isset($in['filter_manufacturer_id']) && $in['filter_manufacturer_id'] !== '' ? (int)$in['filter_manufacturer_id'] : '',
			'filter_status'          => isset($in['filter_status']) && $in['filter_status'] !== '' ? (int)$in['filter_status'] : '',
			'filter_product_id_from' => (int)($in['filter_product_id_from'] ?? 0),
			'filter_product_id_to'   => (int)($in['filter_product_id_to'] ?? 0)
		];
	}

	private function ensureStorageDir(): string {
		$dir = DIR_STORAGE . 'excelport/';

		if (!is_dir($dir)) {
			mkdir($dir, 0755, true);
		}

		if (!is_file($dir . 'index.html')) {
			file_put_contents($dir . 'index.html', '');
		}

		return $dir;
	}

	private function pruneOldFiles(string $dir): void {
		$cutoff = time() - 7200;

		foreach (glob($dir . '*.xlsx') ?: [] as $file) {
			if (is_file($file) && filemtime($file) < $cutoff) {
				@unlink($file);
			}
		}
	}
}

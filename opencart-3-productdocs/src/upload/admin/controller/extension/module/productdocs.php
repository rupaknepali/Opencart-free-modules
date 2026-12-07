<?php
/**
 * Product Documents for OpenCart 3: upload files once, attach them to products and show them in a Documents tab.
 */
class ControllerExtensionModuleProductdocs extends Controller {
	private $error = array();

	// Never stored, whatever the setting says: files a web server could run or a browser could execute.
	const BLOCKED = array('php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'htm', 'html', 'shtml', 'xhtml', 'js', 'svg', 'htaccess', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh');

	private function defaults(): array {
		return array(
			'module_productdocs_status'     => 0,
			'module_productdocs_tab'        => array(),
			'module_productdocs_login'      => 0,
			'module_productdocs_extensions' => 'pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,csv,txt,rtf,zip,jpg,jpeg,png,webp,dwg,dxf,stp,step'
		);
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns null for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_productdocs');

		$data = array();

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language('extension/module/productdocs');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$token = 'user_token=' . $this->session->data['user_token'];

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->validateSetting($languages)) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_productdocs', array(
				'module_productdocs_status'     => (int)!empty($this->request->post['module_productdocs_status']),
				'module_productdocs_tab'        => $this->tabs($languages),
				'module_productdocs_login'      => (int)!empty($this->request->post['module_productdocs_login']),
				'module_productdocs_extensions' => implode(',', $this->extensions((string)$this->request->post['module_productdocs_extensions']))
			));

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('extension/module/productdocs', $token, true));
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/productdocs', $token, true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_tab'] = isset($this->error['tab']) ? $this->error['tab'] : array();
		$data['error_extensions'] = isset($this->error['extensions']) ? $this->error['extensions'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/productdocs', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['add'] = $this->url->link('extension/module/productdocs/form', $token, true);
		$data['delete'] = $this->url->link('extension/module/productdocs/delete', $token, true);

		$data += $this->setting();

		// After a failed save, show what was entered.
		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$data['module_productdocs_status'] = (int)!empty($this->request->post['module_productdocs_status']);
			$data['module_productdocs_tab'] = $this->tabs($languages);
			$data['module_productdocs_login'] = (int)!empty($this->request->post['module_productdocs_login']);
			$data['module_productdocs_extensions'] = html_entity_decode((string)$this->request->post['module_productdocs_extensions'], ENT_QUOTES, 'UTF-8');
		}

		$data['languages'] = $languages;

		// The documents list.
		$filter = isset($this->request->get['filter_product']) ? trim(html_entity_decode($this->request->get['filter_product'], ENT_QUOTES, 'UTF-8')) : '';
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = 20;

		$this->load->model('extension/module/productdocs');

		$data['documents'] = array();

		foreach ($this->model_extension_module_productdocs->getDocuments($filter, ($page - 1) * $limit, $limit) as $row) {
			$data['documents'][] = array(
				'document_id' => $row['document_id'],
				'name'        => $row['name'],
				'mask'        => $row['mask'],
				'size'        => $this->size((int)$row['size']),
				'products'    => (int)$row['products'],
				'downloads'   => (int)$row['downloads'],
				'status'      => (int)$row['status'],
				'sort_order'  => (int)$row['sort_order'],
				'edit'        => $this->url->link('extension/module/productdocs/form', $token . '&document_id=' . $row['document_id'], true)
			);
		}

		$total = $this->model_extension_module_productdocs->getTotalDocuments($filter);

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link('extension/module/productdocs', $token . '&filter_product=' . urlencode($filter) . '&page={page}', true);

		$data['pagination'] = $pagination->render();
		$data['filter_product'] = $filter;
		$data['filter_url'] = $this->url->link('extension/module/productdocs', $token, true);
		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/productdocs', $data));
	}

	private function tabs(array $languages): array {
		$tabs = array();

		foreach ($languages as $language) {
			// Request data arrives HTML-encoded; keep the plain text and escape it where it is shown.
			$tabs[$language['language_id']] = isset($this->request->post['module_productdocs_tab'][$language['language_id']]) ? trim(html_entity_decode((string)$this->request->post['module_productdocs_tab'][$language['language_id']], ENT_QUOTES, 'UTF-8')) : '';
		}

		return $tabs;
	}

	private function validateSetting(array $languages): bool {
		if (!$this->user->hasPermission('modify', 'extension/module/productdocs')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		foreach ($this->tabs($languages) as $language_id => $tab) {
			if (utf8_strlen($tab) < 1 || utf8_strlen($tab) > 64) {
				$this->error['tab'][$language_id] = $this->language->get('error_tab');
			}
		}

		if (!$this->extensions(isset($this->request->post['module_productdocs_extensions']) ? (string)$this->request->post['module_productdocs_extensions'] : '')) {
			$this->error['extensions'] = $this->language->get('error_extensions');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}

	public function form(): void {
		$this->load->language('extension/module/productdocs');

		$this->document->setTitle($this->language->get('heading_document'));

		$this->load->model('extension/module/productdocs');
		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		$token = 'user_token=' . $this->session->data['user_token'];

		$document_id = isset($this->request->get['document_id']) ? (int)$this->request->get['document_id'] : 0;

		$document = $document_id ? $this->model_extension_module_productdocs->getDocument($document_id) : array();

		if ($document_id && !$document) {
			$this->response->redirect($this->url->link('extension/module/productdocs', $token, true));
		}

		$names = array();

		foreach ($languages as $language) {
			$names[$language['language_id']] = isset($this->request->post['name'][$language['language_id']]) ? trim(html_entity_decode((string)$this->request->post['name'][$language['language_id']], ENT_QUOTES, 'UTF-8')) : '';
		}

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$this->validateDocument($names, $document_id);

			$file = isset($this->request->files['file']) ? $this->request->files['file'] : array();
			$upload = !empty($file['name']);

			$save = array(
				'name'       => $names,
				'product'    => array_map('intval', isset($this->request->post['product']) ? (array)$this->request->post['product'] : array()),
				'sort_order' => isset($this->request->post['sort_order']) ? (int)$this->request->post['sort_order'] : 0,
				'status'     => (int)!empty($this->request->post['status'])
			);

			if (!$this->error && $upload) {
				$stored = $this->store($file);

				if (isset($stored['error'])) {
					$this->error['file'] = $stored['error'];
					$this->error['warning'] = $this->language->get('error_warning');
				} else {
					$save += $stored;
				}
			}

			if (!$this->error) {
				if ($document_id) {
					$this->model_extension_module_productdocs->editDocument($document_id, $save);

					// The old file is no longer needed once a new one is saved.
					if ($upload) {
						$this->unlink($document['filename']);
					}
				} else {
					$this->model_extension_module_productdocs->addDocument($save);
				}

				$this->session->data['success'] = $this->language->get('text_saved');

				$this->response->redirect($this->url->link('extension/module/productdocs', $token, true));
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/productdocs', $token, true)),
			array('text' => $this->language->get('heading_document'), 'href' => $this->url->link('extension/module/productdocs/form', $token . ($document_id ? '&document_id=' . $document_id : ''), true))
		);

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_name'] = isset($this->error['name']) ? $this->error['name'] : array();
		$data['error_file'] = isset($this->error['file']) ? $this->error['file'] : '';

		$data['action'] = $this->url->link('extension/module/productdocs/form', $token . ($document_id ? '&document_id=' . $document_id : ''), true);
		$data['cancel'] = $this->url->link('extension/module/productdocs', $token, true);

		$data['languages'] = $languages;

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$data['names'] = $names;
			$data['sort_order'] = isset($this->request->post['sort_order']) ? (int)$this->request->post['sort_order'] : 0;
			$data['status'] = (int)!empty($this->request->post['status']);

			$this->load->model('catalog/product');

			$data['products'] = array();

			foreach (isset($this->request->post['product']) ? (array)$this->request->post['product'] : array() as $product_id) {
				$product = $this->model_catalog_product->getProduct((int)$product_id);

				if ($product) {
					$data['products'][] = array('product_id' => $product['product_id'], 'name' => $product['name']);
				}
			}
		} else {
			$data['names'] = $document ? $this->model_extension_module_productdocs->getNames($document_id) : array();
			$data['sort_order'] = $document ? (int)$document['sort_order'] : 0;
			$data['status'] = $document ? (int)$document['status'] : 1;
			$data['products'] = $document ? $this->model_extension_module_productdocs->getProducts($document_id) : array();
		}

		$data['current'] = $document ? sprintf($this->language->get('text_current'), $document['mask'], $this->size((int)$document['size'])) : '';

		$setting = $this->setting();

		$data['accept'] = '.' . str_replace(',', ',.', $setting['module_productdocs_extensions']);
		$data['text_max'] = sprintf($this->language->get('text_max'), $this->size($this->maxUpload()));

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/productdocs_form', $data));
	}

	private function validateDocument(array $names, int $document_id): void {
		if (!$this->user->hasPermission('modify', 'extension/module/productdocs')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		foreach ($names as $language_id => $name) {
			if (utf8_strlen($name) < 1 || utf8_strlen($name) > 128) {
				$this->error['name'][$language_id] = $this->language->get('error_name');
			}
		}

		if (!$document_id && empty($this->request->files['file']['name'])) {
			$this->error['file'] = $this->language->get('error_file');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}
	}

	public function delete(): void {
		$this->load->language('extension/module/productdocs');

		if ($this->request->server['REQUEST_METHOD'] == 'POST' && $this->user->hasPermission('modify', 'extension/module/productdocs')) {
			$this->load->model('extension/module/productdocs');

			foreach (array_map('intval', isset($this->request->post['selected']) ? (array)$this->request->post['selected'] : array()) as $document_id) {
				$document = $this->model_extension_module_productdocs->getDocument($document_id);

				if ($document) {
					$this->model_extension_module_productdocs->deleteDocument($document_id);
					$this->unlink($document['filename']);
				}
			}

			$this->session->data['success'] = $this->language->get('text_deleted');
		}

		$this->response->redirect($this->url->link('extension/module/productdocs', 'user_token=' . $this->session->data['user_token'], true));
	}

	/**
	 * Check an uploaded file and move it to storage/productdocs/ under a name nobody can guess.
	 */
	private function store(array $file): array {
		if (!isset($file['tmp_name'], $file['error']) || $file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
			return array('error' => $this->language->get('error_upload'));
		}

		// The request object HTML-encodes the original name (A&B.pdf arrives as A&amp;B.pdf).
		$mask = basename(html_entity_decode((string)$file['name'], ENT_QUOTES, 'UTF-8'));
		$mask = preg_replace('/[^\w .()&+,-]+/u', '_', $mask);
		$mask = utf8_substr(trim($mask, ' .'), 0, 120);

		$extension = utf8_strtolower(pathinfo($mask, PATHINFO_EXTENSION));

		$setting = $this->setting();
		$allowed = $this->extensions((string)$setting['module_productdocs_extensions']);

		if ($extension === '' || !in_array($extension, $allowed)) {
			return array('error' => sprintf($this->language->get('error_type'), implode(', ', $allowed)));
		}

		$dir = DIR_STORAGE . 'productdocs/';

		if (!is_dir($dir) && !mkdir($dir, 0755, true) || !is_writable($dir)) {
			return array('error' => $this->language->get('error_storage'));
		}

		if (!is_file($dir . 'index.html')) {
			file_put_contents($dir . 'index.html', '');
		}

		$filename = $mask . '.' . token(32);

		if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
			return array('error' => $this->language->get('error_upload'));
		}

		return array('filename' => $filename, 'mask' => $mask, 'size' => (int)filesize($dir . $filename));
	}

	private function unlink(string $filename): void {
		$path = DIR_STORAGE . 'productdocs/' . basename($filename);

		if ($filename !== '' && is_file($path)) {
			unlink($path);
		}
	}

	/**
	 * "PDF, .docx ,zip" -> array('pdf', 'docx', 'zip'), without the blocked types.
	 */
	private function extensions(string $text): array {
		$list = array();

		foreach (explode(',', utf8_strtolower(html_entity_decode($text, ENT_QUOTES, 'UTF-8'))) as $extension) {
			$extension = trim($extension, " .\t\n\r");

			if (preg_match('/^[a-z0-9]{1,10}$/', $extension) && !in_array($extension, self::BLOCKED)) {
				$list[] = $extension;
			}
		}

		return array_values(array_unique($list));
	}

	private function maxUpload(): int {
		$sizes = array();

		foreach (array('upload_max_filesize', 'post_max_size') as $key) {
			$value = trim((string)ini_get($key));
			$number = (int)$value;
			$unit = strtolower(substr($value, -1));

			if ($unit == 'g') {
				$number *= 1073741824;
			} elseif ($unit == 'm') {
				$number *= 1048576;
			} elseif ($unit == 'k') {
				$number *= 1024;
			}

			if ($number > 0) {
				$sizes[] = $number;
			}
		}

		return $sizes ? min($sizes) : 0;
	}

	private function size(int $bytes): string {
		if ($bytes >= 1048576) {
			return round($bytes / 1048576, 1) . ' MB';
		}

		return max(1, round($bytes / 1024)) . ' KB';
	}

	public function install(): void {
		$this->load->model('extension/module/productdocs');

		$this->model_extension_module_productdocs->install();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('productdocs_tab');
		$this->model_setting_event->addEvent('productdocs_tab', 'catalog/view/product/product/after', 'extension/module/productdocs/product');

		$this->model_setting_event->deleteEventByCode('productdocs_delete');
		$this->model_setting_event->addEvent('productdocs_delete', 'admin/model/catalog/product/deleteProduct/after', 'extension/module/productdocs/deleteProduct');

		// Save the defaults, with the tab called Documents in every language.
		$this->load->model('localisation/language');

		$setting = $this->setting();

		if (!$setting['module_productdocs_tab']) {
			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$setting['module_productdocs_tab'][$language['language_id']] = 'Documents';
			}
		}

		$this->load->model('setting/setting');

		$this->model_setting_setting->editSetting('module_productdocs', $setting);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('productdocs_tab');
		$this->model_setting_event->deleteEventByCode('productdocs_delete');

		// The documents tables and files are kept on purpose: a reinstall brings them back.
	}

	/**
	 * Event: admin/model/catalog/product/deleteProduct/after. Drop the deleted product from every document.
	 */
	public function deleteProduct(&$route, &$args, &$output): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_product` WHERE `product_id` = '" . (int)(isset($args[0]) ? $args[0] : 0) . "'");
	}
}

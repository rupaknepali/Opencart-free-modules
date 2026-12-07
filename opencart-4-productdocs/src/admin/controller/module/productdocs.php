<?php
namespace Opencart\Admin\Controller\Extension\Productdocs\Module;
/**
 * Product Documents: upload files once, attach them to products and show them in a Documents tab.
 */
class Productdocs extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/productdocs/module/productdocs';

	// Never stored, whatever the setting says: files a web server could run or a browser could execute.
	private const BLOCKED = ['php', 'php3', 'php4', 'php5', 'php7', 'php8', 'phtml', 'phar', 'pht', 'htm', 'html', 'shtml', 'xhtml', 'js', 'svg', 'htaccess', 'cgi', 'pl', 'py', 'asp', 'aspx', 'jsp', 'sh'];

	private function defaults(): array {
		return [
			'module_productdocs_status'     => 0,
			'module_productdocs_tab'        => [],
			'module_productdocs_login'      => 0,
			'module_productdocs_extensions' => 'pdf,doc,docx,xls,xlsx,ppt,pptx,odt,ods,csv,txt,rtf,zip,jpg,jpeg,png,webp,dwg,dxf,stp,step'
		];
	}

	private function setting(): array {
		$this->load->model('setting/setting');

		// Config::get() returns '' for keys that were never saved, so read the saved rows directly.
		$setting = $this->model_setting_setting->getSetting('module_productdocs');

		$data = [];

		foreach ($this->defaults() as $key => $value) {
			$data[$key] = array_key_exists($key, $setting) ? $setting[$key] : $value;
		}

		return $data;
	}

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
		$data['add'] = $this->url->link($this->route . '.form', $token);
		$data['list_url'] = $this->url->link($this->route . '.list', $token);

		$data += $this->setting();

		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$data['list'] = $this->getList();

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function list(): void {
		$this->load->language($this->route);

		$this->response->setOutput($this->getList());
	}

	private function getList(): string {
		$filter = trim((string)($this->request->get['filter_product'] ?? ''));
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = 20;

		$token = 'user_token=' . $this->session->data['user_token'];

		$this->load->model($this->route);

		$data['documents'] = [];

		foreach ($this->model_extension_productdocs_module_productdocs->getDocuments($filter, ($page - 1) * $limit, $limit) as $row) {
			$data['documents'][] = [
				'document_id' => $row['document_id'],
				'name'        => $row['name'],
				'mask'        => $row['mask'],
				'size'        => $this->size((int)$row['size']),
				'products'    => (int)$row['products'],
				'downloads'   => (int)$row['downloads'],
				'status'      => (int)$row['status'],
				'sort_order'  => (int)$row['sort_order'],
				'edit'        => $this->url->link($this->route . '.form', $token . '&document_id=' . $row['document_id'])
			];
		}

		$total = $this->model_extension_productdocs_module_productdocs->getTotalDocuments($filter);

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link($this->route . '.list', $token . '&filter_product=' . urlencode($filter) . '&page={page}')
		]);

		$data['delete'] = $this->url->link($this->route . '.delete', $token);

		return $this->load->view($this->route . '_list', $data);
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$this->load->model('localisation/language');

		$tabs = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			// Request data arrives HTML-encoded; keep the plain text and escape it where it is shown.
			$tab = trim(html_entity_decode((string)($post['module_productdocs_tab'][$language['language_id']] ?? ''), ENT_QUOTES, 'UTF-8'));

			if (oc_strlen($tab) < 1 || oc_strlen($tab) > 64) {
				$json['error']['tab-' . $language['language_id']] = $this->language->get('error_tab');
			}

			$tabs[$language['language_id']] = $tab;
		}

		$extensions = $this->extensions((string)($post['module_productdocs_extensions'] ?? ''));

		if (!$extensions) {
			$json['error']['extensions'] = $this->language->get('error_extensions');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_productdocs', [
				'module_productdocs_status'     => (int)!empty($post['module_productdocs_status']),
				'module_productdocs_tab'        => $tabs,
				'module_productdocs_login'      => (int)!empty($post['module_productdocs_login']),
				'module_productdocs_extensions' => implode(',', $extensions)
			]);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function form(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_document'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$document_id = (int)($this->request->get['document_id'] ?? 0);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)],
			['text' => $this->language->get('heading_document'), 'href' => '']
		];

		$data['save'] = $this->url->link($this->route . '.saveDocument', $token);
		$data['back'] = $this->url->link($this->route, $token);

		$this->load->model($this->route);
		$this->load->model('localisation/language');

		$data['languages'] = $this->model_localisation_language->getLanguages();

		$document = $document_id ? $this->model_extension_productdocs_module_productdocs->getDocument($document_id) : [];

		$data['document_id'] = $document ? (int)$document['document_id'] : 0;
		$data['names'] = $document ? $this->model_extension_productdocs_module_productdocs->getNames($document_id) : [];
		$data['products'] = $document ? $this->model_extension_productdocs_module_productdocs->getProducts($document_id) : [];
		$data['sort_order'] = $document ? (int)$document['sort_order'] : 0;
		$data['status'] = $document ? (int)$document['status'] : 1;
		$data['current'] = $document ? sprintf($this->language->get('text_current'), $document['mask'], $this->size((int)$document['size'])) : '';

		$setting = $this->setting();

		$data['accept'] = '.' . str_replace(',', ',.', $setting['module_productdocs_extensions']);
		$data['text_max'] = sprintf($this->language->get('text_max'), $this->size($this->maxUpload()));

		$data['user_token'] = $this->session->data['user_token'];

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route . '_form', $data));
	}

	public function saveDocument(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$this->load->model($this->route);
		$this->load->model('localisation/language');

		$post = $this->request->post;

		$document_id = (int)($post['document_id'] ?? 0);

		if ($document_id && !$this->model_extension_productdocs_module_productdocs->getDocument($document_id)) {
			$json['error']['warning'] = $this->language->get('error_not_found');
		}

		$names = [];

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			// Request data arrives HTML-encoded; keep the plain text and escape it where it is shown.
			$name = trim(html_entity_decode((string)($post['name'][$language['language_id']] ?? ''), ENT_QUOTES, 'UTF-8'));

			if (oc_strlen($name) < 1 || oc_strlen($name) > 128) {
				$json['error']['name-' . $language['language_id']] = $this->language->get('error_name');
			}

			$names[$language['language_id']] = $name;
		}

		$file = $this->request->files['file'] ?? [];
		$upload = !empty($file['name']);

		if (!$upload && !$document_id) {
			$json['error']['file'] = $this->language->get('error_file');
		}

		$data = [
			'name'       => $names,
			'product'    => array_map('intval', (array)($post['product'] ?? [])),
			'sort_order' => (int)($post['sort_order'] ?? 0),
			'status'     => (int)!empty($post['status'])
		];

		if (!$json && $upload) {
			$stored = $this->store($file);

			if (isset($stored['error'])) {
				$json['error']['file'] = $stored['error'];
			} else {
				$data += $stored;
			}
		}

		if (!$json) {
			if ($document_id) {
				// The old file is no longer needed once a new one is saved.
				$old = $this->model_extension_productdocs_module_productdocs->getDocument($document_id);

				$this->model_extension_productdocs_module_productdocs->editDocument($document_id, $data);

				if ($upload) {
					$this->unlink($old['filename']);
				}
			} else {
				$document_id = $this->model_extension_productdocs_module_productdocs->addDocument($data);
			}

			$document = $this->model_extension_productdocs_module_productdocs->getDocument($document_id);

			$json['document_id'] = $document_id;
			$json['current'] = sprintf($this->language->get('text_current'), $document['mask'], $this->size((int)$document['size']));
			$json['success'] = $this->language->get('text_saved');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function delete(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model($this->route);

			foreach (array_map('intval', (array)($this->request->post['selected'] ?? [])) as $document_id) {
				$document = $this->model_extension_productdocs_module_productdocs->getDocument($document_id);

				if ($document) {
					$this->model_extension_productdocs_module_productdocs->deleteDocument($document_id);
					$this->unlink($document['filename']);
				}
			}

			$json['success'] = $this->language->get('text_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Check an uploaded file and move it to storage/productdocs/ under a name nobody can guess.
	 */
	private function store(array $file): array {
		if (!isset($file['tmp_name'], $file['error']) || $file['error'] != UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name'])) {
			return ['error' => $this->language->get('error_upload')];
		}

		// The request object HTML-encodes the original name (A&B.pdf arrives as A&amp;B.pdf).
		$mask = basename(html_entity_decode((string)$file['name'], ENT_QUOTES, 'UTF-8'));
		$mask = preg_replace('/[^\w .()&+,-]+/u', '_', $mask);
		$mask = oc_substr(trim($mask, ' .'), 0, 120);

		$extension = oc_strtolower(pathinfo($mask, PATHINFO_EXTENSION));

		$allowed = $this->extensions((string)$this->setting()['module_productdocs_extensions']);

		if ($extension === '' || !in_array($extension, $allowed)) {
			return ['error' => sprintf($this->language->get('error_type'), implode(', ', $allowed))];
		}

		$dir = DIR_STORAGE . 'productdocs/';

		if (!is_dir($dir) && !mkdir($dir, 0755, true) || !is_writable($dir)) {
			return ['error' => $this->language->get('error_storage')];
		}

		if (!is_file($dir . 'index.html')) {
			file_put_contents($dir . 'index.html', '');
		}

		$filename = $mask . '.' . oc_token(32);

		if (!move_uploaded_file($file['tmp_name'], $dir . $filename)) {
			return ['error' => $this->language->get('error_upload')];
		}

		return ['filename' => $filename, 'mask' => $mask, 'size' => (int)filesize($dir . $filename)];
	}

	private function unlink(string $filename): void {
		$path = DIR_STORAGE . 'productdocs/' . basename($filename);

		if ($filename !== '' && is_file($path)) {
			unlink($path);
		}
	}

	/**
	 * "PDF, .docx ,zip" -> ['pdf', 'docx', 'zip'], without the blocked types.
	 */
	private function extensions(string $text): array {
		$list = [];

		foreach (explode(',', oc_strtolower($text)) as $extension) {
			$extension = trim($extension, " .\t\n\r");

			if (preg_match('/^[a-z0-9]{1,10}$/', $extension) && !in_array($extension, self::BLOCKED)) {
				$list[] = $extension;
			}
		}

		return array_values(array_unique($list));
	}

	private function maxUpload(): int {
		$bytes = function(string $value): int {
			$number = (int)$value;

			return match (strtolower(substr(trim($value), -1))) {
				'g' => $number * 1073741824,
				'm' => $number * 1048576,
				'k' => $number * 1024,
				default => $number
			};
		};

		$sizes = array_filter([$bytes((string)ini_get('upload_max_filesize')), $bytes((string)ini_get('post_max_size'))]);

		return $sizes ? min($sizes) : 0;
	}

	private function size(int $bytes): string {
		if ($bytes >= 1048576) {
			return round($bytes / 1048576, 1) . ' MB';
		}

		return max(1, round($bytes / 1024)) . ' KB';
	}

	public function install(): void {
		$this->load->model($this->route);

		$this->model_extension_productdocs_module_productdocs->install();

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('productdocs_tab');
		$this->model_setting_event->addEvent(['code' => 'productdocs_tab', 'description' => 'Product Documents: Documents tab on the product page', 'trigger' => 'catalog/view/product/product/after', 'action' => 'extension/productdocs/module/productdocs.product', 'status' => 1, 'sort_order' => 0]);

		$this->model_setting_event->deleteEventByCode('productdocs_delete');
		$this->model_setting_event->addEvent(['code' => 'productdocs_delete', 'description' => 'Product Documents: forget a deleted product', 'trigger' => 'admin/model/catalog/product.deleteProduct/after', 'action' => 'extension/productdocs/module/productdocs.deleteProduct', 'status' => 1, 'sort_order' => 0]);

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
	 * Event: admin/model/catalog/product.deleteProduct/after. Drop the deleted product from every document.
	 */
	public function deleteProduct(string &$route, array &$args): void {
		$this->db->query("DELETE FROM `" . DB_PREFIX . "productdocs_product` WHERE `product_id` = '" . (int)($args[0] ?? 0) . "'");
	}
}

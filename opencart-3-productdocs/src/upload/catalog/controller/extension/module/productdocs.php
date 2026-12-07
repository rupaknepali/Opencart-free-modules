<?php
/**
 * Product Documents for OpenCart 3: the Documents tab on the product page and the download link behind each file.
 */
class ControllerExtensionModuleProductdocs extends Controller {
	// Shown in the browser; everything else is downloaded.
	const INLINE = array('pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp');

	// Font Awesome 4 icons, as used by the default OpenCart 3 theme.
	const ICONS = array(
		'pdf'  => 'fa-file-pdf-o', 'doc' => 'fa-file-word-o', 'docx' => 'fa-file-word-o', 'odt' => 'fa-file-word-o', 'rtf' => 'fa-file-word-o',
		'xls'  => 'fa-file-excel-o', 'xlsx' => 'fa-file-excel-o', 'ods' => 'fa-file-excel-o', 'csv' => 'fa-file-excel-o',
		'ppt'  => 'fa-file-powerpoint-o', 'pptx' => 'fa-file-powerpoint-o', 'zip' => 'fa-file-archive-o',
		'jpg'  => 'fa-file-image-o', 'jpeg' => 'fa-file-image-o', 'png' => 'fa-file-image-o', 'webp' => 'fa-file-image-o'
	);

	/**
	 * Event: catalog/view/product/product/after. Add a Documents tab after the Description, Specification and Reviews tabs.
	 */
	public function product(&$route, &$data, &$output): void {
		if (!$this->config->get('module_productdocs_status') || empty($data['product_id'])) {
			return;
		}

		$this->load->model('extension/module/productdocs');

		$documents = $this->model_extension_module_productdocs->getDocuments((int)$data['product_id']);

		if (!$documents) {
			return;
		}

		// Loading the file with $this->load->language() would overwrite the product page's own texts.
		$_ = array();

		require(modification(DIR_LANGUAGE . 'en-gb/extension/module/productdocs.php'));

		$file = DIR_LANGUAGE . $this->config->get('config_language') . '/extension/module/productdocs.php';

		if (is_file($file)) {
			require(modification($file));
		}

		$tabs = (array)$this->config->get('module_productdocs_tab');
		$title = isset($tabs[$this->config->get('config_language_id')]) ? trim((string)$tabs[$this->config->get('config_language_id')]) : '';

		if ($title === '') {
			$title = $_['text_tab'];
		}

		$title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' (' . count($documents) . ')';

		$locked = $this->config->get('module_productdocs_login') && !$this->customer->isLogged();

		$items = '';

		foreach ($documents as $document) {
			$extension = strtolower(pathinfo($document['mask'], PATHINFO_EXTENSION));
			$icon = isset(self::ICONS[$extension]) ? self::ICONS[$extension] : 'fa-file-text-o';
			$meta = strtoupper($extension) . ' &middot; ' . $this->size((int)$document['size']);
			$name = htmlspecialchars(html_entity_decode((string)$document['name'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			if ($locked) {
				$items .= '<tr><td style="width: 48px;"><i class="fa ' . $icon . ' fa-2x text-muted"></i></td><td>' . $name . '<br/><small class="text-muted">' . $meta . '</small></td><td></td></tr>';
			} else {
				$href = $this->url->link('extension/module/productdocs/download', 'document_id=' . (int)$document['document_id']);

				$items .= '<tr><td style="width: 48px;"><i class="fa ' . $icon . ' fa-2x text-muted"></i></td><td><a href="' . $href . '" target="_blank" rel="nofollow">' . $name . '</a><br/><small class="text-muted">' . $meta . '</small></td><td class="text-right"><a href="' . $href . '" target="_blank" rel="nofollow" class="btn btn-default btn-sm"><i class="fa fa-download"></i> ' . $_['text_download'] . '</a></td></tr>';
			}
		}

		// A table, because the default theme styles every link inside .list-group as a menu item.
		$body = '<table class="table table-hover productdocs"><tbody>' . $items . '</tbody></table>';

		if ($locked) {
			$login = $this->url->link('extension/module/productdocs/login', 'product_id=' . (int)$data['product_id']);

			$body .= '<p class="text-muted">' . sprintf($_['text_login'], $login) . '</p>';
		}

		// The default theme: <ul class="nav nav-tabs"> ... </ul> <div class="tab-content">.
		$nav = strpos($output, '<ul class="nav nav-tabs">');
		$end = $nav !== false ? strpos($output, '</ul>', $nav) : false;
		$content = $end !== false ? strpos($output, '<div class="tab-content">', $end) : false;

		if ($nav !== false && $end !== false && $content !== false) {
			$output = substr_replace($output, '<div class="tab-pane" id="tab-productdocs">' . $body . '</div>', $content + strlen('<div class="tab-content">'), 0);
			$output = substr_replace($output, '<li><a href="#tab-productdocs" data-toggle="tab">' . $title . '</a></li>', $end, 0);

			return;
		}

		// Themes without tabs: a Documents section before the footer.
		$pos = strripos($output, '<footer');

		if ($pos !== false) {
			$output = substr_replace($output, '<div class="container"><section id="productdocs"><h3>' . $title . '</h3>' . $body . '</section></div>', $pos, 0);
		}
	}

	/**
	 * The "log in" link: come back to the product page after logging in.
	 */
	public function login(): void {
		$product_id = isset($this->request->get['product_id']) ? (int)$this->request->get['product_id'] : 0;

		if ($product_id) {
			$this->session->data['redirect'] = $this->url->link('product/product', 'product_id=' . $product_id);
		}

		$this->response->redirect($this->url->link('account/login', '', true));
	}

	/**
	 * index.php?route=extension/module/productdocs/download&document_id=N
	 */
	public function download() {
		if (!$this->config->get('module_productdocs_status')) {
			return new Action('error/not_found');
		}

		$document_id = isset($this->request->get['document_id']) ? (int)$this->request->get['document_id'] : 0;

		if ($this->config->get('module_productdocs_login') && !$this->customer->isLogged()) {
			$this->response->redirect($this->url->link('account/login', '', true));
		}

		$this->load->model('extension/module/productdocs');

		$document = $this->model_extension_module_productdocs->getDownload($document_id);

		$file = $document ? DIR_STORAGE . 'productdocs/' . basename($document['filename']) : '';

		if (!$document || !is_file($file)) {
			return new Action('error/not_found');
		}

		$this->model_extension_module_productdocs->addDownload($document_id);

		$mask = $document['mask'];
		$extension = strtolower(pathinfo($mask, PATHINFO_EXTENSION));
		$inline = isset(self::INLINE[$extension]);

		// ASCII name for old browsers, the real name for the rest.
		$ascii = preg_replace('/[^\x20-\x7E]|["\\\\]/', '_', $mask);

		if (ob_get_level()) {
			ob_end_clean();
		}

		header('Content-Type: ' . ($inline ? self::INLINE[$extension] : 'application/octet-stream'));
		header('Content-Disposition: ' . ($inline ? 'inline' : 'attachment') . '; filename="' . $ascii . '"; filename*=UTF-8\'\'' . rawurlencode($mask));
		header('Content-Length: ' . filesize($file));
		header('X-Content-Type-Options: nosniff');
		header('Cache-Control: private, max-age=0, must-revalidate');

		readfile($file);

		exit();
	}

	private function size(int $bytes): string {
		if ($bytes >= 1048576) {
			return round($bytes / 1048576, 1) . ' MB';
		}

		return max(1, round($bytes / 1024)) . ' KB';
	}
}

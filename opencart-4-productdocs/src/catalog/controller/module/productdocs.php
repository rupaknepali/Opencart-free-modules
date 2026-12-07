<?php
namespace Opencart\Catalog\Controller\Extension\Productdocs\Module;
/**
 * Product Documents: the Documents tab on the product page and the download link behind each file.
 */
class Productdocs extends \Opencart\System\Engine\Controller {
	// Shown in the browser; everything else is downloaded.
	private const INLINE = ['pdf' => 'application/pdf', 'jpg' => 'image/jpeg', 'jpeg' => 'image/jpeg', 'png' => 'image/png', 'webp' => 'image/webp'];

	private const ICONS = [
		'pdf'  => 'fa-file-pdf', 'doc' => 'fa-file-word', 'docx' => 'fa-file-word', 'odt' => 'fa-file-word', 'rtf' => 'fa-file-word',
		'xls'  => 'fa-file-excel', 'xlsx' => 'fa-file-excel', 'ods' => 'fa-file-excel', 'csv' => 'fa-file-csv',
		'ppt'  => 'fa-file-powerpoint', 'pptx' => 'fa-file-powerpoint', 'zip' => 'fa-file-zipper',
		'jpg'  => 'fa-file-image', 'jpeg' => 'fa-file-image', 'png' => 'fa-file-image', 'webp' => 'fa-file-image'
	];

	/**
	 * Event: catalog/view/product/product/after. Add a Documents tab after the Description, Specification and Reviews tabs.
	 */
	public function product(string &$route, array &$data, string &$output): void {
		if (!$this->config->get('module_productdocs_status') || empty($data['product_id'])) {
			return;
		}

		$this->load->model('extension/productdocs/module/productdocs');

		$documents = $this->model_extension_productdocs_module_productdocs->getDocuments((int)$data['product_id']);

		if (!$documents) {
			return;
		}

		$this->load->language('extension/productdocs/module/productdocs', 'productdocs');

		$language = $this->config->get('config_language');
		$tabs = (array)$this->config->get('module_productdocs_tab');
		$title = trim((string)($tabs[$this->config->get('config_language_id')] ?? ''));

		if ($title === '') {
			$title = $this->language->get('productdocs_text_tab');
		}

		$title = htmlspecialchars($title, ENT_QUOTES, 'UTF-8') . ' (' . count($documents) . ')';

		$locked = $this->config->get('module_productdocs_login') && !$this->customer->isLogged();

		$items = '';

		foreach ($documents as $document) {
			$extension = strtolower(pathinfo($document['mask'], PATHINFO_EXTENSION));
			$icon = self::ICONS[$extension] ?? 'fa-file-lines';
			$meta = strtoupper($extension) . ' &middot; ' . $this->size((int)$document['size']);
			$name = htmlspecialchars(html_entity_decode((string)$document['name'], ENT_QUOTES, 'UTF-8'), ENT_QUOTES, 'UTF-8');

			if ($locked) {
				$items .= '<li class="list-group-item d-flex align-items-center gap-3"><i class="fa-solid ' . $icon . ' fa-2x text-secondary"></i><div class="flex-grow-1">' . $name . '<div class="small text-muted">' . $meta . '</div></div></li>';
			} else {
				$href = $this->url->link('extension/productdocs/module/productdocs.download', 'language=' . $language . '&document_id=' . (int)$document['document_id']);

				$items .= '<li class="list-group-item d-flex align-items-center gap-3"><i class="fa-solid ' . $icon . ' fa-2x text-secondary"></i><div class="flex-grow-1"><a href="' . $href . '" target="_blank" rel="nofollow">' . $name . '</a><div class="small text-muted">' . $meta . '</div></div><a href="' . $href . '" target="_blank" rel="nofollow" class="btn btn-outline-primary btn-sm"><i class="fa-solid fa-download"></i> ' . $this->language->get('productdocs_text_download') . '</a></li>';
			}
		}

		$body = '<ul class="list-group productdocs mb-3">' . $items . '</ul>';

		if ($locked) {
			$back = $this->url->link('product/product', 'language=' . $language . '&product_id=' . (int)$data['product_id']);
			$login = $this->url->link('account/login', 'language=' . $language . '&redirect=' . urlencode(html_entity_decode($back, ENT_QUOTES, 'UTF-8')));

			$body .= '<p class="text-muted">' . sprintf($this->language->get('productdocs_text_login'), $login) . '</p>';
		}

		// The default theme: <ul class="nav nav-tabs"> ... </ul> <div class="tab-content">.
		$nav = strpos($output, '<ul class="nav nav-tabs">');
		$end = $nav !== false ? strpos($output, '</ul>', $nav) : false;
		$content = $end !== false ? strpos($output, '<div class="tab-content">', $end) : false;

		if ($nav !== false && $end !== false && $content !== false) {
			$pane = '<div id="tab-productdocs" class="tab-pane fade mb-4">' . $body . '</div>';

			$output = substr_replace($output, $pane, $content + strlen('<div class="tab-content">'), 0);
			$output = substr_replace($output, '<li class="nav-item"><a href="#tab-productdocs" data-bs-toggle="tab" class="nav-link">' . $title . '</a></li>', $end, 0);

			return;
		}

		// Themes without tabs: a Documents section before the footer.
		$pos = strripos($output, '<footer');

		if ($pos !== false) {
			$output = substr_replace($output, '<div class="container"><section id="productdocs" class="mb-4"><h2 class="h4">' . $title . '</h2>' . $body . '</section></div>', $pos, 0);
		}
	}

	/**
	 * index.php?route=extension/productdocs/module/productdocs.download&document_id=N
	 */
	public function download(): ?\Opencart\System\Engine\Action {
		if (!$this->config->get('module_productdocs_status')) {
			return new \Opencart\System\Engine\Action('error/not_found');
		}

		$document_id = (int)($this->request->get['document_id'] ?? 0);

		if ($this->config->get('module_productdocs_login') && !$this->customer->isLogged()) {
			$this->response->redirect($this->url->link('account/login', 'language=' . $this->config->get('config_language')));
		}

		$this->load->model('extension/productdocs/module/productdocs');

		$document = $this->model_extension_productdocs_module_productdocs->getDownload($document_id);

		$file = $document ? DIR_STORAGE . 'productdocs/' . basename($document['filename']) : '';

		if (!$document || !is_file($file)) {
			return new \Opencart\System\Engine\Action('error/not_found');
		}

		$this->model_extension_productdocs_module_productdocs->addDownload($document_id);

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

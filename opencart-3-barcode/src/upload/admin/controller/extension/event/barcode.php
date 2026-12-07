<?php
/**
 * Barcode Labels and Scanner for OpenCart 3: Catalog menu links and the Print labels button on Catalog > Products.
 */
class ControllerExtensionEventBarcode extends Controller {
	/**
	 * Read the texts from the file instead of loading it: loading would replace the page's own texts,
	 * such as heading_title, because the menu is built before the page prints them.
	 */
	private function text(): array {
		$_ = array();

		require(DIR_LANGUAGE . 'en-gb/extension/module/barcode.php');

		$file = DIR_LANGUAGE . basename((string)$this->config->get('config_admin_language')) . '/extension/module/barcode.php';

		if (is_file($file)) {
			require($file);
		}

		return $_;
	}

	/**
	 * Trigger: admin/view/common/column_left/before
	 */
	public function menu(string &$route, array &$args): void {
		if (!$this->config->get('module_barcode_status') || !$this->user->hasPermission('access', 'extension/module/barcode') || empty($args['menus'])) {
			return;
		}

		$text = $this->text();
		$token = 'user_token=' . $this->session->data['user_token'];

		foreach ($args['menus'] as &$menu) {
			if (isset($menu['id']) && $menu['id'] == 'menu-catalog') {
				$menu['children'][] = array('name' => $text['menu_labels'], 'href' => $this->url->link('extension/module/barcode/labels', $token, true), 'children' => array());
				$menu['children'][] = array('name' => $text['menu_scan'], 'href' => $this->url->link('extension/module/barcode/scan', $token, true), 'children' => array());

				break;
			}
		}
	}

	/**
	 * Trigger: admin/view/catalog/product_list/after. A Print labels button that takes the ticked products.
	 */
	public function productList(string &$route, array &$args, &$output): void {
		if (!$this->config->get('module_barcode_status') || !$this->user->hasPermission('access', 'extension/module/barcode')) {
			return;
		}

		$text = $this->text();

		$url = str_replace('&amp;', '&', $this->url->link('extension/module/barcode/labels', 'user_token=' . $this->session->data['user_token'], true));

		$button = '<button type="button" id="button-barcode-labels" data-toggle="tooltip" title="' . htmlspecialchars($text['button_labels']) . '" class="btn btn-default"><i class="fa fa-barcode"></i></button> ';
		$script = '<script>$(document).on("click", "#button-barcode-labels", function () { var ids = $("#form-product input[name^=\'selected\']:checked").map(function () { return this.value; }).get(); if (!ids.length) { alert(' . json_encode($text['text_select']) . '); return; } location = ' . json_encode($url) . ' + "&product_ids=" + ids.join(","); });</script>';

		// The buttons at the top right of Catalog > Products: put ours first.
		$pos = strpos($output, '<div class="pull-right">');

		if ($pos !== false) {
			$output = substr_replace($output, $button, $pos + strlen('<div class="pull-right">'), 0);
			$output = str_replace('</body>', $script . '</body>', $output);
		}
	}
}

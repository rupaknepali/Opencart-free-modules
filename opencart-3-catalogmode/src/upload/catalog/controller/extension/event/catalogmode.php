<?php
/**
 * CatalogMode storefront events for OpenCart 3.0.x.
 */
class ControllerExtensionEventCatalogmode extends Controller {
	private function isActiveForVisitor(): bool {
		if (!(int)$this->config->get('module_catalogmode_status')) {
			return false;
		}
		if ((int)$this->config->get('module_catalogmode_guests_only') && $this->customer->isLogged()) {
			return false;
		}
		$groups = (array)$this->config->get('module_catalogmode_customer_groups');
		$groups = array_values(array_filter(array_map('intval', $groups)));
		if ($groups) {
			$currentGroup = $this->customer->isLogged()
				? (int)$this->customer->getGroupId()
				: (int)$this->config->get('config_customer_group_id');
			if (!in_array($currentGroup, $groups, true)) {
				return false;
			}
		}
		return true;
	}

	public function header(&$route, &$data, &$output): void {
		if (!$this->isActiveForVisitor()) {
			return;
		}

		$hidePrices = (int)$this->config->get('module_catalogmode_hide_prices');
		$hideCart = (int)$this->config->get('module_catalogmode_hide_cart');
		$notice = trim((string)$this->config->get('module_catalogmode_notice'));

		$css = array();
		if ($hidePrices) {
			$css[] = '.price, .price-new, .price-old, .price-tax, .product-thumb .price, .list-unstyled h2 { display: none !important; }';
		}
		if ($hideCart) {
			$css[] = '#button-cart, #cart, .button-group button[onclick*="cart.add"], a[href*="checkout/cart"], a[href*="checkout/checkout"] { display: none !important; }';
		}

		if ($css && strpos($output, '</head>') !== false) {
			$styleTag = "\n<style id=\"catalogmode-css\">\n" . implode("\n", $css) . "\n</style>\n";
			$output = preg_replace('/<\/head>/i', $styleTag . '</head>', $output, 1);
		}
		if ($notice !== '') {
			$safe = htmlspecialchars($notice, ENT_QUOTES, 'UTF-8');
			$output .= "\n" . '<div id="catalogmode-banner" class="alert alert-warning text-center" style="margin-bottom:0;border-radius:0;"><i class="fa fa-eye"></i> ' . $safe . '</div>' . "\n";
		}
	}

	public function product(&$route, &$data, &$output): void {
		if (!$this->isActiveForVisitor()) {
			return;
		}
		$btnText = trim((string)$this->config->get('module_catalogmode_button_text'));
		if ($btnText === '') {
			$btnText = 'Contact Us to Order';
		}
		$btnUrl = trim((string)$this->config->get('module_catalogmode_button_url'));
		if ($btnUrl === '') {
			$btnUrl = $this->url->link('information/contact', '', true);
		}
		$productName = isset($data['heading_title']) ? strip_tags((string)$data['heading_title']) : '';
		if ($productName !== '' && strpos($btnUrl, '?') !== false) {
			$btnUrl .= '&product=' . rawurlencode($productName);
		}

		$cta = '<div id="catalogmode-cta" style="margin:15px 0;">'
			. '<a href="' . htmlspecialchars($btnUrl, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary btn-lg btn-block">'
			. '<i class="fa fa-envelope"></i> ' . htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8')
			. '</a></div>';

		if (preg_match('/(<div[^>]*id=["\']product["\'][^>]*>)/i', $output)) {
			$output = preg_replace('/(<div[^>]*id=["\']product["\'][^>]*>)/i', '$1' . $cta, $output, 1);
		} else {
			$output .= $cta;
		}
	}

	public function blockCart() {
		if (!$this->isActiveForVisitor() || !(int)$this->config->get('module_catalogmode_block_checkout')) {
			return null;
		}
		$notice = trim((string)$this->config->get('module_catalogmode_notice'));
		if ($notice === '') {
			$notice = 'Online ordering is currently disabled (Catalog Mode).';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array('error' => $notice)));
		return new Action('extension/event/catalogmode/noop');
	}

	public function blockCheckout() {
		if (!$this->isActiveForVisitor() || !(int)$this->config->get('module_catalogmode_block_checkout')) {
			return null;
		}
		$this->response->redirect($this->url->link('common/home', '', true));
		return new Action('extension/event/catalogmode/noop');
	}

	public function noop(): void {
	}
}

<?php
namespace Opencart\Catalog\Controller\Extension\Catalogmode\Event;
/**
 * CatalogMode storefront events: inject showcase CSS/banner, add inquiry CTA on product pages,
 * and optionally block cart/checkout endpoints when Catalog Mode applies to the current visitor.
 */
class Catalogmode extends \Opencart\System\Engine\Controller {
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

	public function header(string &$route, array &$args, mixed &$output): void {
		if (!$this->isActiveForVisitor()) {
			return;
		}

		$hidePrices = (int)$this->config->get('module_catalogmode_hide_prices');
		$hideCart = (int)$this->config->get('module_catalogmode_hide_cart');
		$notice = trim((string)$this->config->get('module_catalogmode_notice'));

		$css = [];
		if ($hidePrices) {
			$css[] = '.price, .price-new, .price-old, .price-tax, .product-thumb .price { display: none !important; }';
		}
		if ($hideCart) {
			$css[] = '#button-cart, #header-cart, form[data-oc-toggle="ajax"] button[formaction*="cart.add"], .button-group button[onclick*="cart"], button[aria-label="Add to Cart"], a[href*="checkout/cart"], a[href*="checkout/checkout"] { display: none !important; }';
		}

		if ($css && str_contains($output, '</head>')) {
			$styleTag = "\n<style id=\"catalogmode-css\">\n" . implode("\n", $css) . "\n</style>\n";
			$output = preg_replace('/<\/head>/i', $styleTag . '</head>', $output, 1);
		}
		if ($notice !== '') {
			$safe = htmlspecialchars($notice, ENT_QUOTES, 'UTF-8');
			$banner = "\n" . '<div id="catalogmode-banner" class="alert alert-warning text-center rounded-0 mb-0 py-2" style="font-size:0.95rem;"><i class="fa-solid fa-eye me-2"></i>' . $safe . '</div>' . "\n";
			$output .= $banner;
		}
	}

	public function product(string &$route, array &$args, mixed &$output): void {
		if (!$this->isActiveForVisitor()) {
			return;
		}
		$btnText = trim((string)$this->config->get('module_catalogmode_button_text'));
		if ($btnText === '') {
			$btnText = 'Contact Us to Order';
		}
		$btnUrl = trim((string)$this->config->get('module_catalogmode_button_url'));
		if ($btnUrl === '') {
			$btnUrl = $this->url->link('information/contact', 'language=' . $this->config->get('config_language'));
		}

		$productName = isset($args['heading_title']) ? strip_tags((string)$args['heading_title']) : '';
		if ($productName !== '' && str_contains($btnUrl, '?')) {
			$btnUrl .= '&product=' . rawurlencode($productName);
		}

		$cta = '<div id="catalogmode-cta" class="d-grid gap-2 my-3">'
			. '<a href="' . htmlspecialchars($btnUrl, ENT_QUOTES, 'UTF-8') . '" class="btn btn-primary btn-lg">'
			. '<i class="fa-solid fa-envelope me-2"></i>' . htmlspecialchars($btnText, ENT_QUOTES, 'UTF-8')
			. '</a></div>';

		if (preg_match('/(<div[^>]*id=["\']product["\'][^>]*>)/i', $output)) {
			$output = preg_replace('/(<div[^>]*id=["\']product["\'][^>]*>)/i', '$1' . $cta, $output, 1);
		} else {
			$output .= $cta;
		}
	}

	public function blockCart(): ?\Opencart\System\Engine\Action {
		if (!$this->isActiveForVisitor() || !(int)$this->config->get('module_catalogmode_block_checkout')) {
			return null;
		}
		$notice = trim((string)$this->config->get('module_catalogmode_notice'));
		if ($notice === '') {
			$notice = 'Online ordering is currently disabled (Catalog Mode).';
		}
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(['error' => $notice]));
		return new \Opencart\System\Engine\Action('extension/catalogmode/event/catalogmode.noop');
	}

	public function blockCheckout(): ?\Opencart\System\Engine\Action {
		if (!$this->isActiveForVisitor() || !(int)$this->config->get('module_catalogmode_block_checkout')) {
			return null;
		}
		$this->response->redirect($this->url->link('common/home', 'language=' . $this->config->get('config_language'), true));
		return new \Opencart\System\Engine\Action('extension/catalogmode/event/catalogmode.noop');
	}

	public function noop(): void {
	}
}

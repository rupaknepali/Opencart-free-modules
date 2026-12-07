<?php
/**
 * Solo One-Product Theme for OpenCart 3.
 *
 * The theme has no copies of the Default templates: OpenCart falls back to them. These event handlers
 * (added on install) do the work, and each one does nothing unless the store's theme is Solo:
 * - catalog/view/common/header/after: font, colors, stylesheet, script and body classes on every page
 * - catalog/controller/common/header/before: the homepage title and description come from the product
 * - catalog/view/common/home/before: the homepage becomes a landing page for one product
 * - catalog/controller/checkout/cart/add/after: one product per order, and the checkout URL in the reply
 * - catalog/controller/checkout/cart/before: "Skip the cart page"
 * - catalog/view/product/* and extension/module/* before: the buy-now button text
 */
class ControllerExtensionThemeSolotheme extends Controller {
	private const VERSION = '1.1.0';

	private static $product = null;

	private function active(): bool {
		return $this->config->get('config_theme') == 'solotheme' && $this->config->get('theme_solotheme_status');
	}

	/**
	 * A theme setting; '' or a missing key falls back to the default.
	 */
	private function get(string $key, $default = '') {
		$value = $this->config->get('theme_solotheme_' . $key);

		return $value === '' || $value === null ? $default : $value;
	}

	private function color(string $key, string $default): string {
		$value = (string)$this->get('color_' . $key, $default);

		return preg_match('/^#[0-9a-fA-F]{6}$/', $value) ? strtolower($value) : $default;
	}

	private function fontStack(): array {
		$sans = ', system-ui, -apple-system, "Segoe UI", Roboto, sans-serif';
		$serif = ', Georgia, "Times New Roman", serif';

		$fonts = [
			'Outfit'           => ['"Outfit"' . $sans, 'Outfit:wght@400;500;600;700;800'],
			'Inter'            => ['"Inter"' . $sans, 'Inter:wght@400;500;600;700;800'],
			'Poppins'          => ['"Poppins"' . $sans, 'Poppins:wght@400;500;600;700;800'],
			'Space Grotesk'    => ['"Space Grotesk"' . $sans, 'Space+Grotesk:wght@400;500;600;700'],
			'DM Sans'          => ['"DM Sans"' . $sans, 'DM+Sans:wght@400;500;600;700;800'],
			'Playfair Display' => ['"Playfair Display"' . $serif, 'Playfair+Display:wght@400;600;700;800'],
			'Fraunces'         => ['"Fraunces"' . $serif, 'Fraunces:wght@400;600;700;800'],
			'system'           => ['system-ui, -apple-system, "Segoe UI", Roboto, "Helvetica Neue", Arial, sans-serif', '']
		];

		$font = $fonts[$this->get('font', 'Outfit')] ?? $fonts['Outfit'];

		if ($this->get('font_source', 'google') == 'system') {
			$font = [strpos($font[0], 'Georgia') !== false ? 'Georgia, "Times New Roman", serif' : $fonts['system'][0], ''];
		}

		return $font;
	}

	private function base(): string {
		$https = !empty($this->request->server['HTTPS']) && $this->request->server['HTTPS'] != 'off';

		return (string)($https ? ($this->config->get('config_ssl') ?: HTTPS_SERVER) : ($this->config->get('config_url') ?: HTTP_SERVER));
	}

	/**
	 * Event: catalog/view/common/header/after.
	 */
	public function header(&$route, &$args, &$output): void {
		if (!$this->active()) {
			return;
		}

		list($stack, $family) = $this->fontStack();

		$primary = $this->color('primary', '#7c5cff');
		$accent = $this->color('accent', '#ff8a3d');
		$background = $this->color('background', '#0b0b14');
		$text = $this->color('text', '#f4f4fb');

		$rgb = function (string $hex): string {
			return implode(',', sscanf($hex, '#%02x%02x%02x'));
		};

		$head = '';

		if ($family) {
			$head .= '<link rel="preconnect" href="https://fonts.googleapis.com">' . "\n";
			$head .= '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' . "\n";
			$head .= '<link href="https://fonts.googleapis.com/css2?family=' . $family . '&display=swap" rel="stylesheet">' . "\n";
		}

		$head .= '<link href="' . $this->base() . 'catalog/view/theme/solotheme/stylesheet/solotheme.css?v=' . self::VERSION . '" rel="stylesheet">' . "\n";
		$head .= '<style id="solotheme-vars">:root{--solo-primary:' . $primary . ';--solo-primary-rgb:' . $rgb($primary) . ';--solo-accent:' . $accent . ';--solo-accent-rgb:' . $rgb($accent) . ';--solo-bg:' . $background . ';--solo-bg-rgb:' . $rgb($background) . ';--solo-text:' . $text . ';--solo-text-rgb:' . $rgb($text) . ';--solo-font:' . $stack . ';}</style>' . "\n";

		$config = [
			'buyNow'   => (bool)$this->get('buy_now', 1),
			'cartInfo' => html_entity_decode($this->url->link('common/cart/info'), ENT_QUOTES, 'UTF-8'),
			'checkout' => html_entity_decode($this->url->link('checkout/checkout', '', true), ENT_QUOTES, 'UTF-8')
		];

		$head .= '<script>window.solotheme=' . json_encode($config, JSON_HEX_TAG | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES) . ';</script>' . "\n";
		$head .= '<script src="' . $this->base() . 'catalog/view/javascript/solotheme/solotheme.js?v=' . self::VERSION . '" defer></script>' . "\n";

		if (($pos = stripos($output, '</head>')) !== false) {
			$output = substr_replace($output, $head, $pos, 0);
		}

		$classes = 'solo solo-' . ($this->get('scheme', 'dark') == 'light' ? 'light' : 'dark') . ($this->get('minimal_header', 1) ? ' solo-minimal' : '');

		// Other extensions may already have added a class to <body>.
		$output = preg_replace_callback('/<body([^>]*)>/', function ($m) use ($classes) {
			if (preg_match('/class="([^"]*)"/', $m[1])) {
				return '<body' . preg_replace('/class="([^"]*)"/', 'class="$1 ' . $classes . '"', $m[1], 1) . '>';
			}

			return '<body' . $m[1] . ' class="' . $classes . '">';
		}, $output, 1);
	}

	/**
	 * The promoted product, or [] when none is set or it is disabled / not in this store.
	 */
	private function product(): array {
		if (self::$product === null) {
			$this->load->model('catalog/product');

			self::$product = $this->model_catalog_product->getProduct((int)$this->get('product_id', 0)) ?: [];
		}

		return self::$product;
	}

	private function isHome(): bool {
		return in_array($this->request->get['route'] ?? 'common/home', ['', 'common/home']);
	}

	/**
	 * Event: catalog/controller/common/header/before. The home controller sets the store's meta title,
	 * so the product's title and description go in here, just before the header reads them.
	 */
	public function homeMeta(&$route, &$args): void {
		if (!$this->active() || !$this->isHome() || !($product_info = $this->product())) {
			return;
		}

		$this->document->setTitle($product_info['meta_title'] ?: $product_info['name']);

		if ($product_info['meta_description']) {
			$this->document->setDescription($product_info['meta_description']);
		}

		if ($product_info['meta_keyword']) {
			$this->document->setKeywords($product_info['meta_keyword']);
		}
	}

	/**
	 * Event: catalog/view/common/home/before. Returning HTML replaces the homepage; the home controller
	 * has already built the header and footer, so they are reused.
	 */
	public function home(&$route, &$args, &$code) {
		if (!$this->active() || !($product_info = $this->product())) {
			return null;
		}

		$this->load->language('extension/theme/solotheme');
		$this->load->model('catalog/product');
		$this->load->model('catalog/review');
		$this->load->model('tool/image');

		$product_id = (int)$product_info['product_id'];
		$currency = $this->session->data['currency'];
		$tax_class_id = (int)$product_info['tax_class_id'];
		$show_price = $this->customer->isLogged() || !$this->config->get('config_customer_price');

		$data = $args;

		foreach ($this->language->all() as $key => $value) {
			if (strpos($key, 'solo_') === 0) {
				$data[$key] = $value;
			}
		}

		$data['product_id'] = $product_id;
		$data['name'] = $product_info['name'];
		$data['href'] = $this->url->link('product/product', 'product_id=' . $product_id);
		$data['add'] = $this->url->link('checkout/cart/add');
		$data['effect'] = in_array($this->get('effect'), ['book', 'tilt', 'spin']) ? $this->get('effect') : 'book';

		// Headline: *word* is colored.
		$headline = (string)$this->get('headline');

		if ($headline === '') {
			$headline = html_entity_decode($product_info['name'], ENT_QUOTES, 'UTF-8');
		}

		$data['headline'] = preg_replace('/\*([^*]+)\*/', '<span class="solo-grad">$1</span>', htmlspecialchars($headline, ENT_QUOTES, 'UTF-8'));

		$subheadline = (string)$this->get('subheadline');

		$data['subheadline'] = $subheadline !== '' ? htmlspecialchars($subheadline, ENT_QUOTES, 'UTF-8') : $product_info['meta_description'];

		$data['eyebrow'] = (string)$this->get('eyebrow');
		$data['guarantee'] = (string)$this->get('guarantee');
		$data['button_buy'] = (string)$this->get('button_text', 'Buy now');

		// Images: main image first, then the additional images.
		$images = [];

		if ($product_info['image'] && is_file(DIR_IMAGE . $product_info['image'])) {
			$images[] = $product_info['image'];
		}

		foreach ($this->model_catalog_product->getProductImages($product_id) as $result) {
			if (is_file(DIR_IMAGE . $result['image'])) {
				$images[] = $result['image'];
			}
		}

		if (!$images) {
			$images[] = 'placeholder.png';
		}

		$data['image'] = $this->model_tool_image->resize($images[0], 800, 800);
		$data['thumb'] = $this->model_tool_image->resize($images[0], 96, 96);
		$data['cover'] = $this->model_tool_image->resize($images[0], 600, 900);
		$data['images'] = [];

		foreach (array_slice($images, 0, 8) as $image) {
			$data['images'][] = [
				'thumb' => $this->model_tool_image->resize($image, 500, 500),
				'popup' => $this->model_tool_image->resize($image, 1200, 1200)
			];
		}

		// The 3D carousel needs a few faces to make a ring: repeat the images up to 6.
		$data['spin'] = [];

		while (count($data['spin']) < max(6, count($data['images']))) {
			$data['spin'][] = $data['images'][count($data['spin']) % count($data['images'])];
		}

		// Price, special and saving.
		$data['price'] = false;
		$data['special'] = false;
		$data['saving'] = false;

		if ($show_price) {
			$data['price'] = $this->currency->format($this->tax->calculate($product_info['price'], $tax_class_id, $this->config->get('config_tax')), $currency);

			if ((float)$product_info['special'] && (float)$product_info['price'] > 0) {
				$data['special'] = $this->currency->format($this->tax->calculate($product_info['special'], $tax_class_id, $this->config->get('config_tax')), $currency);
				$data['saving'] = sprintf($this->language->get('solo_text_save'), round((1 - $product_info['special'] / $product_info['price']) * 100));
			}
		}

		$data['rating'] = (int)$product_info['rating'];
		$data['review_total'] = $this->config->get('config_review_status') ? (int)$product_info['reviews'] : 0;
		$data['text_review_total'] = sprintf($this->language->get('solo_text_reviews'), $data['review_total']);

		$data['in_stock'] = $product_info['quantity'] > 0 || $this->config->get('config_stock_checkout');
		$data['minimum'] = max(1, (int)$product_info['minimum']);

		// Options: simple types render on the landing page. A file upload or a subscription (recurring)
		// profile needs the full product page, so the button links there instead.
		$data['options'] = [];
		$data['needs_product_page'] = (bool)$this->model_catalog_product->getProfiles($product_id);

		foreach ($this->model_catalog_product->getProductOptions($product_id) as $option) {
			if (!in_array($option['type'], ['select', 'radio', 'checkbox', 'text', 'textarea', 'date', 'time', 'datetime'])) {
				$data['needs_product_page'] = true;

				continue;
			}

			$values = [];

			foreach ($option['product_option_value'] as $option_value) {
				if (!$option_value['subtract'] || $option_value['quantity'] > 0) {
					$price = false;

					if ($show_price && (float)$option_value['price']) {
						$price = $option_value['price_prefix'] . $this->currency->format($this->tax->calculate($option_value['price'], $tax_class_id, $this->config->get('config_tax') ? 'P' : false), $currency);
					}

					$values[] = [
						'product_option_value_id' => (int)$option_value['product_option_value_id'],
						'name'                    => $option_value['name'],
						'price'                   => $price
					];
				}
			}

			$data['options'][] = [
				'product_option_id' => (int)$option['product_option_id'],
				'name'              => $option['name'],
				'type'              => $option['type'],
				'value'             => $option['value'],
				'required'          => (int)$option['required'],
				'values'            => $values
			];
		}

		// Benefits: "icon | title | text" per line.
		$data['features'] = [];

		foreach (preg_split('/\r\n|\r|\n/', (string)$this->get('features')) as $line) {
			$parts = array_map('trim', explode('|', $line));

			if (count($parts) == 2) {
				array_unshift($parts, 'fa-star');
			}

			if (count($parts) >= 3 && $parts[1] !== '') {
				$data['features'][] = [
					'icon'  => preg_match('/^fa-[a-z0-9-]+$/', $parts[0]) ? $parts[0] : 'fa-star',
					'title' => $parts[1],
					'text'  => $parts[2]
				];
			}
		}

		$data['features'] = array_slice($data['features'], 0, 6);

		$data['description'] = $this->get('show_description', 1) ? html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8') : '';
		// The details as a book whose pages turn while the shopper scrolls: the cover, a title page,
		// the sample text and a last page with the buy button. A spread shows two pages, so the count is kept odd
		// to leave the last page on the right.
		$data['pages'] = [];

		$style = $this->get('details_style', 'auto');

		if ($this->get('show_description', 1) && ($style == 'flip' || ($style == 'auto' && $data['effect'] == 'book'))) {
			$text_pages = $this->bookPages(html_entity_decode($product_info['description'], ENT_QUOTES, 'UTF-8'), (string)$this->get('sample_pages'));

			if ($text_pages) {
				$data['pages'][] = ['type' => 'cover'];
				$data['pages'][] = ['type' => 'title'];

				foreach ($text_pages as $i => $html) {
					$data['pages'][] = ['type' => 'text', 'html' => $html, 'number' => $i + 1];
				}

				if (count($data['pages']) % 2) {
					$data['pages'][] = ['type' => 'blank'];
				}

				$data['pages'][] = ['type' => 'end'];

				$data['description'] = '';
			}
		}

		$data['attribute_groups'] = $this->get('show_specs', 1) ? $this->model_catalog_product->getProductAttributes($product_id) : [];
		$data['reviews'] = [];

		if ($this->get('show_reviews', 1) && $this->config->get('config_review_status')) {
			foreach ($this->model_catalog_review->getReviewsByProductId($product_id, 0, 6) as $result) {
				$data['reviews'][] = [
					'author' => $result['author'],
					'text'   => nl2br(htmlspecialchars(utf8_substr(strip_tags(html_entity_decode($result['text'], ENT_QUOTES, 'UTF-8')), 0, 320), ENT_QUOTES, 'UTF-8')),
					'rating' => (int)$result['rating'],
					'date'   => date($this->language->get('date_format_short'), strtotime($result['date_added']))
				];
			}
		}

		$data['show_marquee'] = (bool)$this->get('show_marquee', 1);
		$data['show_gallery'] = $this->get('show_gallery', 1) && count($data['images']) > 1;
		$data['sticky_bar'] = (bool)$this->get('sticky_bar', 1);
		$data['particles'] = (bool)$this->get('particles', 1);

		$data['offer_end'] = '';

		$offer_end = (string)$this->get('offer_end');

		if ($offer_end !== '' && strtotime($offer_end) > time()) {
			$data['offer_end'] = date('c', strtotime($offer_end));
		}

		return $this->load->view('extension/solotheme/landing', $data);
	}

	/**
	 * Splits the sample text (or, when it is empty, the product description) into book pages of about the same length.
	 * Sample text: a blank line between paragraphs, "---" on its own line starts a page, "# " starts a heading.
	 * Returns up to 24 pages of HTML.
	 */
	private function bookPages(string $description, string $sample): array {
		if (trim($sample) === '') {
			$html = preg_replace('#<(script|style)[^>]*>.*?</\1>#si', '', $description);
			$html = preg_replace('#<h[1-6][^>]*>(.*?)</h[1-6]>#si', "\n\n# $1\n\n", $html);
			$html = preg_replace('#<br\s*/?>#i', "\n", $html);
			$html = preg_replace('#<li[^>]*>#i', '&bull; ', $html);
			$html = preg_replace('#</(p|div|li|tr|blockquote|ul|ol|table|section)>#i', "\n\n", $html);

			$sample = html_entity_decode(strip_tags($html), ENT_QUOTES, 'UTF-8');
		}

		// Characters that fit on one page; the page's font size grows with its width, so this holds on every screen.
		$budget = 680;

		$pages = [];
		$page = '';
		$used = 0;

		$flush = function () use (&$pages, &$page, &$used): void {
			if ($page !== '') {
				$pages[] = $page;
			}

			$page = '';
			$used = 0;
		};

		$escape = fn(string $text): string => htmlspecialchars($text, ENT_QUOTES, 'UTF-8');

		foreach (preg_split('/^[ \t]*-{3,}[ \t]*$/m', str_replace(["\r\n", "\r"], "\n", $sample)) as $chunk) {
			$flush();

			foreach (preg_split('/\n[ \t]*\n/', trim($chunk)) as $block) {
				$text = trim(preg_replace('/\s+/u', ' ', $block));

				if ($text === '') {
					continue;
				}

				if ($text[0] == '#') {
					$text = trim(ltrim($text, '#'));
					$cost = 80 + utf8_strlen($text);

					// keep a heading together with the start of its text
					if ($used && $used + $cost + 120 > $budget) {
						$flush();
					}

					$page .= '<h4>' . $escape($text) . '</h4>';
					$used += $cost;

					continue;
				}

				if ($used + 60 > $budget) {
					$flush();
				}

				$words = explode(' ', $text);
				$line = [];
				$continued = false;
				$used += 25;

				foreach ($words as $word) {
					$length = utf8_strlen($word) + 1;

					if ($line && $used + $length > $budget) {
						// the paragraph goes on over the page
						$page .= '<p class="' . ($continued ? 'solo-cont ' : '') . 'solo-cut">' . $escape(implode(' ', $line)) . '</p>';
						$flush();

						$line = [];
						$continued = true;
					}

					$line[] = $word;
					$used += $length;
				}

				$page .= '<p' . ($continued ? ' class="solo-cont"' : '') . '>' . $escape(implode(' ', $line)) . '</p>';
			}
		}

		$flush();

		return array_slice($pages, 0, 24);
	}

	/**
	 * Event: catalog/controller/checkout/cart/add/after. Product cards use common.js cart.add(), which follows
	 * json.redirect; solotheme.js follows it on the product page and the landing page.
	 */
	public function added(&$route, &$args, &$output): void {
		if (!$this->active()) {
			return;
		}

		$json = json_decode($this->response->getOutput(), true);

		if (!is_array($json) || empty($json['success']) || !empty($json['error'])) {
			return;
		}

		if ($this->get('single_item', 0)) {
			$product_id = (int)($this->request->post['product_id'] ?? 0);
			$quantity = max(1, (int)($this->request->post['quantity'] ?? 1));
			$latest = 0;

			// cart->add() merges a repeat add into the same line, so keep the newest line for this product
			// and set its quantity to what the shopper asked for.
			foreach ($this->cart->getProducts() as $product) {
				if ($product['product_id'] == $product_id && $product['cart_id'] > $latest) {
					$latest = (int)$product['cart_id'];
				}
			}

			foreach ($this->cart->getProducts() as $product) {
				if ($product['cart_id'] != $latest) {
					$this->cart->remove((int)$product['cart_id']);
				}
			}

			if ($latest) {
				$this->cart->update($latest, $quantity);
			}
		}

		if ($this->get('buy_now', 1)) {
			$json['redirect'] = html_entity_decode($this->url->link('checkout/checkout', '', true), ENT_QUOTES, 'UTF-8');

			$this->response->setOutput(json_encode($json));
		}
	}

	/**
	 * Event: catalog/controller/checkout/cart/before. With "Skip the cart page" on, a cart with items opens checkout.
	 */
	public function cartPage(&$route, &$args): void {
		if ($this->active() && $this->get('skip_cart', 0) && $this->cart->hasProducts() && $this->cart->hasStock()) {
			$this->response->redirect($this->url->link('checkout/checkout', '', true));
		}
	}

	/**
	 * Events: catalog/view/product/* and catalog/view/extension/module/* before. The buy-now button text.
	 * OpenCart 3 adds the language strings to the view data in a later view/*\/before event that only fills
	 * keys that are not set yet, so button_cart is set here even before it exists.
	 */
	public function buttonText(&$route, &$args, &$code): void {
		if ($this->active() && $this->get('buy_now', 1) && $this->get('button_text') !== '') {
			$args['button_cart'] = htmlspecialchars((string)$this->get('button_text'), ENT_QUOTES, 'UTF-8');
		}
	}
}

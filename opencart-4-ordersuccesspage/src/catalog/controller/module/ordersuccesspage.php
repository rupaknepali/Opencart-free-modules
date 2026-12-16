<?php
namespace Opencart\Catalog\Controller\Extension\Ordersuccesspage\Module;
/**
 * OrderSuccessPage: renders full order details, next-order coupon offer,
 * related/promoted products, and custom multilingual content on checkout/success.
 */
class Ordersuccesspage extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/ordersuccesspage/module/ordersuccesspage';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_ordersuccesspage_module_ordersuccesspage;
	}

	private function settings(): array {
		$store_id = (int)$this->config->get('config_store_id');
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_ordersuccesspage', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_ordersuccesspage', 0);
		}

		$defaults = [
			'module_ordersuccesspage_status'           => 0,
			'module_ordersuccesspage_show_order_info'  => 1,
			'module_ordersuccesspage_show_addresses'   => 1,
			'module_ordersuccesspage_show_products'    => 1,
			'module_ordersuccesspage_show_images'      => 1,
			'module_ordersuccesspage_show_comment'     => 1,
			'module_ordersuccesspage_date_format'      => 'F j, Y',
			'module_ordersuccesspage_coupon_status'    => 1,
			'module_ordersuccesspage_coupon_type'      => 'P',
			'module_ordersuccesspage_coupon_discount'  => 10,
			'module_ordersuccesspage_coupon_min_total' => 0,
			'module_ordersuccesspage_coupon_days'      => 14,
			'module_ordersuccesspage_show_related'     => 1,
			'module_ordersuccesspage_promoted'         => [],
			'module_ordersuccesspage_promoted_limit'   => 4,
			'module_ordersuccesspage_custom_css'       => '',
			'module_ordersuccesspage_text'             => []
		];

		$out = [];
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		return $out;
	}

	private function textForLang(array $settings): array {
		$lid = (int)$this->config->get('config_language_id');
		$texts = (array)$settings['module_ordersuccesspage_text'];
		$row = $texts[$lid] ?? (reset($texts) ?: []);

		return [
			'heading'     => !empty($row['heading']) ? (string)$row['heading'] : 'Thank you, {firstname}! Order #{order_id} is confirmed.',
			'intro'       => (string)($row['intro'] ?? 'We have received your order of {total} and are preparing it for dispatch.'),
			'coupon_text' => !empty($row['coupon_text']) ? (string)$row['coupon_text'] : 'Enjoy {discount} off your next purchase using code {code} (valid until {expires}).',
			'promo_title' => !empty($row['promo_title']) ? (string)$row['promo_title'] : 'You May Also Like',
			'footer_note' => (string)($row['footer_note'] ?? '')
		];
	}

	private function formatMethod($value): string {
		$raw = html_entity_decode((string)$value, ENT_QUOTES, 'UTF-8');
		$decoded = json_decode($raw, true);
		if (is_array($decoded) && !empty($decoded['name'])) {
			return (string)$decoded['name'];
		}

		return $raw;
	}

	/**
	 * Event: catalog/controller/checkout/success/before
	 */
	public function captureOrder(string &$route, array &$args): void {
		if (!empty($this->session->data['order_id'])) {
			$this->session->data['ordersuccesspage_order_id'] = (int)$this->session->data['order_id'];
		}
	}

	/**
	 * Event: catalog/model/checkout/order.addHistory/after
	 */
	public function captureHistory(string &$route, array &$args, mixed &$output): void {
		$order_id = (int)($args[0] ?? 0);
		if ($order_id > 0 && !empty($this->session->data['order_id']) && (int)$this->session->data['order_id'] === $order_id) {
			$this->session->data['ordersuccesspage_order_id'] = $order_id;
		}
	}

	/**
	 * Event: catalog/view/common/success/after
	 */
	public function render(string &$route, array &$args, string &$output): void {
		if (($this->request->get['route'] ?? '') !== 'checkout/success') {
			return;
		}

		$settings = $this->settings();
		if (empty($settings['module_ordersuccesspage_status'])) {
			return;
		}

		$order_id = (int)($this->session->data['ordersuccesspage_order_id'] ?? 0);
		if (!$order_id) {
			return;
		}

		$order = $this->model()->getOrderDetails($order_id);
		if (!$order) {
			return;
		}

		$this->load->language($this->route);
		$this->load->model('tool/image');
		$this->load->model('catalog/product');

		$date_format = (string)$settings['module_ordersuccesspage_date_format'] ?: 'F j, Y';
		$lang_param = 'language=' . $this->config->get('config_language');
		$currency = (string)$order['currency_code'];
		$currency_val = (float)$order['currency_value'];
		$total_formatted = $this->currency->format((float)$order['total'], $currency, $currency_val);

		$coupon_info = null;
		if (!empty($settings['module_ordersuccesspage_coupon_status'])) {
			$sess_key = 'ordersuccesspage_coupon_' . $order_id;
			if (!empty($this->session->data[$sess_key])) {
				$coupon_info = $this->session->data[$sess_key];
			} else {
				$coupon_info = $this->model()->createThankYouCoupon($order_id, (int)$order['customer_id'], $settings);
				$this->session->data[$sess_key] = $coupon_info;
			}
		}

		$discount_text = '';
		if ($coupon_info) {
			$discount_text = $settings['module_ordersuccesspage_coupon_type'] === 'F'
				? $this->currency->format((float)$settings['module_ordersuccesspage_coupon_discount'], $currency)
				: rtrim(rtrim(number_format((float)$settings['module_ordersuccesspage_coupon_discount'], 2, '.', ''), '0'), '.') . '%';
		}

		$text = $this->textForLang($settings);
		$vars = [
			'{order_id}'  => (string)$order_id,
			'{firstname}' => html_entity_decode((string)$order['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'  => html_entity_decode((string)$order['lastname'], ENT_QUOTES, 'UTF-8'),
			'{total}'     => $total_formatted,
			'{code}'      => $coupon_info['code'] ?? '',
			'{discount}'  => $discount_text,
			'{expires}'   => $coupon_info ? date($date_format, strtotime($coupon_info['date_end'])) : ''
		];

		$show_images = !empty($settings['module_ordersuccesspage_show_images']);
		$products = [];
		$ordered_ids = [];
		foreach ($order['products'] as $p) {
			$ordered_ids[] = (int)$p['product_id'];
			$thumb = '';
			if ($show_images) {
				$img = !empty($p['image']) && is_file(DIR_IMAGE . $p['image']) ? $p['image'] : 'no_image.png';
				$thumb = $this->model_tool_image->resize($img, 60, 60);
			}
			$products[] = [
				'name'     => $p['name'],
				'model'    => $p['model'],
				'options'  => $p['options'],
				'quantity' => (int)$p['quantity'],
				'price'    => $this->currency->format((float)$p['price'] + ($this->config->get('config_tax') ? (float)$p['tax'] : 0), $currency, $currency_val),
				'total'    => $this->currency->format((float)$p['total'] + ($this->config->get('config_tax') ? ((float)$p['tax'] * (int)$p['quantity']) : 0), $currency, $currency_val),
				'thumb'    => $thumb,
				'href'     => html_entity_decode($this->url->link('product/product', $lang_param . '&product_id=' . (int)$p['product_id']), ENT_QUOTES, 'UTF-8')
			];
		}

		$totals = [];
		foreach ($order['totals'] as $t) {
			$totals[] = [
				'title' => $t['title'],
				'text'  => $this->currency->format((float)$t['value'], $currency, $currency_val)
			];
		}

		// Promoted + Related products
		$promo_ids = [];
		foreach ((array)$settings['module_ordersuccesspage_promoted'] as $pid) {
			$pid = (int)$pid;
			if ($pid > 0 && !in_array($pid, $ordered_ids, true)) {
				$promo_ids[] = $pid;
			}
		}
		if (!empty($settings['module_ordersuccesspage_show_related']) && $ordered_ids) {
			foreach ($this->model()->getRelatedProductIds($ordered_ids) as $rid) {
				if (!in_array($rid, $ordered_ids, true)) {
					$promo_ids[] = $rid;
				}
			}
		}
		$promo_ids = array_slice(array_values(array_unique($promo_ids)), 0, max(1, (int)$settings['module_ordersuccesspage_promoted_limit']));

		$promoted = [];
		foreach ($promo_ids as $pid) {
			$info = $this->model_catalog_product->getProduct($pid);
			if (!$info) {
				continue;
			}
			$img = !empty($info['image']) && is_file(DIR_IMAGE . $info['image']) ? $info['image'] : 'no_image.png';
			$price = $this->currency->format($this->tax->calculate((float)$info['price'], (int)$info['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']);
			$special = !empty($info['special']) ? $this->currency->format($this->tax->calculate((float)$info['special'], (int)$info['tax_class_id'], (bool)$this->config->get('config_tax')), $this->session->data['currency']) : '';
			$promoted[] = [
				'product_id' => $pid,
				'name'       => $info['name'],
				'thumb'      => $this->model_tool_image->resize($img, 200, 200),
				'price'      => $price,
				'special'    => $special,
				'href'       => html_entity_decode($this->url->link('product/product', $lang_param . '&product_id=' . $pid), ENT_QUOTES, 'UTF-8')
			];
		}

		$custom_css = html_entity_decode((string)$settings['module_ordersuccesspage_custom_css'], ENT_QUOTES, 'UTF-8');
		$custom_css = preg_replace('#</?(?:style|script)[^>]*>#i', '', $custom_css);

		$data = [
			'custom_heading'  => strtr($text['heading'], $vars),
			'custom_intro'    => strtr($text['intro'], $vars),
			'footer_note'     => strtr($text['footer_note'], $vars),
			'show_order_info' => !empty($settings['module_ordersuccesspage_show_order_info']),
			'show_addresses'  => !empty($settings['module_ordersuccesspage_show_addresses']),
			'show_products'   => !empty($settings['module_ordersuccesspage_show_products']),
			'show_images'     => $show_images,
			'show_comment'    => !empty($settings['module_ordersuccesspage_show_comment']) && trim((string)$order['comment']) !== '',
			'order_id'        => $order_id,
			'date_added'      => date($date_format, strtotime((string)$order['date_added'])),
			'order_status'    => $order['order_status'] ?: 'Pending',
			'payment_method'  => $this->formatMethod($order['payment_method']),
			'shipping_method' => $this->formatMethod($order['shipping_method']),
			'payment_address' => $order['payment_address_html'],
			'shipping_address'=> $order['shipping_address_html'],
			'comment'         => nl2br(htmlspecialchars((string)$order['comment'], ENT_QUOTES, 'UTF-8')),
			'products'        => $products,
			'totals'          => $totals,
			'coupon'          => $coupon_info ? [
				'code'  => $coupon_info['code'],
				'title' => strtr($text['coupon_text'], $vars)
			] : null,
			'promoted_title'  => $text['promo_title'],
			'promoted'        => $promoted,
			'custom_css'      => trim((string)$custom_css),
			'continue_href'   => html_entity_decode($this->url->link('common/home', $lang_param), ENT_QUOTES, 'UTF-8'),
			'text_continue'   => $this->language->get('button_continue') ?: 'Continue',
			'text_copy'       => $this->language->get('text_copy'),
			'text_copied'     => $this->language->get('text_copied')
		];

		$html = $this->load->view($this->route, $data);

		if (preg_match('/(<div[^>]*id=["\']content["\'][^>]*>)(.*?)(<div[^>]*class=["\'][^"\']*text-end[^"\']*["\'][^>]*>.*?<\/div>)/is', $output, $m, PREG_OFFSET_CAPTURE)) {
			$output = substr_replace($output, $m[1][0] . $html, $m[0][1], strlen($m[0][0]));
		} elseif (preg_match('/(<div[^>]*id=["\']content["\'][^>]*>)/i', $output, $m, PREG_OFFSET_CAPTURE)) {
			$pos = $m[0][1] + strlen($m[0][0]);
			$output = substr_replace($output, $html, $pos, 0);
		}
	}
}

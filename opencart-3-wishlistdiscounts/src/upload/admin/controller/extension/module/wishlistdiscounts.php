<?php
/**
 * WishlistDiscounts for OpenCart 3.0.5.1: admin wishlist inspector, archive,
 * personalized & mass coupon mailer, and sent/used coupon tracker.
 */
class ControllerExtensionModuleWishlistdiscounts extends Controller {
	private $error = array();
	private $route = 'extension/module/wishlistdiscounts';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_wishlistdiscounts;
	}

	private function defaults(int $language_id): array {
		return array(
			'module_wishlistdiscounts_status'        => 0,
			'module_wishlistdiscounts_discount_type' => 'P',
			'module_wishlistdiscounts_discount'      => 10,
			'module_wishlistdiscounts_min_total'     => 0,
			'module_wishlistdiscounts_valid_days'    => 7,
			'module_wishlistdiscounts_logged_only'   => 1,
			'module_wishlistdiscounts_prefix'        => 'WISH',
			'module_wishlistdiscounts_text'          => array(
				$language_id => array(
					'email_subject' => 'Save {discount} on your wishlist items at {store}!',
					'email_body'    => "Hi {firstname} {lastname},\n\nItems in your wishlist:\n{wishlist_items}\n\nUse coupon code {code} to get {discount} off (minimum order: {min_total}, valid until {expires}).\n\nShop your wishlist today at {store}!"
				)
			)
		);
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_wishlistdiscounts', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_wishlistdiscounts', 0);
		}

		$data = array();
		foreach ($this->defaults($default_lang_id) as $key => $value) {
			$data[$key] = array_key_exists($key, $saved) ? $saved[$key] : $value;
		}

		return $data;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();

		$this->load->model('localisation/language');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$discount_type = ($post['module_wishlistdiscounts_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$discount = max(0.01, (float)($post['module_wishlistdiscounts_discount'] ?? 10));

			$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_wishlistdiscounts_prefix'] ?? 'WISH')));
			if ($prefix === '') {
				$prefix = 'WISH';
			}

			$texts = array();
			foreach ((array)($post['module_wishlistdiscounts_text'] ?? array()) as $lid => $row) {
				$texts[(int)$lid] = array(
					'email_subject' => trim(html_entity_decode((string)($row['email_subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'email_body'    => trim(html_entity_decode((string)($row['email_body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				);
			}

			$this->model_setting_setting->editSetting('module_wishlistdiscounts', array(
				'module_wishlistdiscounts_status'        => (int)!empty($post['module_wishlistdiscounts_status']),
				'module_wishlistdiscounts_discount_type' => $discount_type,
				'module_wishlistdiscounts_discount'      => $discount,
				'module_wishlistdiscounts_min_total'     => max(0, (float)($post['module_wishlistdiscounts_min_total'] ?? 0)),
				'module_wishlistdiscounts_valid_days'    => max(1, min(365, (int)($post['module_wishlistdiscounts_valid_days'] ?? 7))),
				'module_wishlistdiscounts_logged_only'   => (int)!empty($post['module_wishlistdiscounts_logged_only']),
				'module_wishlistdiscounts_prefix'        => substr($prefix, 0, 10),
				'module_wishlistdiscounts_text'          => $texts
			), $store_id);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link($this->route, $token . '&store_id=' . $store_id, true));
		}

		$this->model()->syncStoreWishlists($store_id);

		$data['error_warning'] = $this->error['warning'] ?? '';
		$data['success'] = $this->session->data['success'] ?? '';
		unset($this->session->data['success']);

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id, true))
		);

		$data['store_id'] = $store_id;
		$data['stores'] = array(array('store_id' => 0, 'name' => $this->language->get('text_default_store')));
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = array('store_id' => (int)$store['store_id'], 'name' => $store['name']);
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token, true), ENT_QUOTES, 'UTF-8');
		$data['action'] = $this->url->link($this->route, $token . '&store_id=' . $store_id, true);
		$data['send_single_url'] = html_entity_decode($this->url->link($this->route . '/sendDiscount', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['mass_send_url'] = html_entity_decode($this->url->link($this->route . '/sendMass', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;

		$default_lang_id = (int)$this->config->get('config_language_id');
		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_wishlistdiscounts_text']) ?: array(
			'email_subject' => 'Save {discount} on your wishlist items at {store}!',
			'email_body'    => "Hi {firstname},\n\nUse coupon {code} for {discount} off before {expires}."
		);
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_wishlistdiscounts_text'][$lid])) {
				$data['module_wishlistdiscounts_text'][$lid] = $fallback;
			}
		}

		$data['currency'] = $this->config->get('config_currency');
		$data['wishlists'] = $this->model()->getCustomerWishlists($store_id, 'active');
		$data['archives'] = $this->model()->getCustomerWishlists($store_id, 'archived');

		foreach ($data['wishlists'] as &$w) {
			$w['customer_href'] = $this->url->link('customer/customer/edit', $token . '&customer_id=' . (int)$w['customer_id'], true);
		}
		unset($w);

		foreach ($data['archives'] as &$a) {
			$a['customer_href'] = $this->url->link('customer/customer/edit', $token . '&customer_id=' . (int)$a['customer_id'], true);
		}
		unset($a);

		$tracking = $this->model()->getTrackingStats($store_id);
		$data['summary'] = $tracking['summary'];
		$data['logs'] = array();
		foreach ($tracking['rows'] as $row) {
			$data['logs'][] = array(
				'customer_id'   => (int)$row['customer_id'],
				'customer_href' => $this->url->link('customer/customer/edit', $token . '&customer_id=' . (int)$row['customer_id'], true),
				'customer_name' => $row['customer_name'],
				'email'         => $row['email'],
				'items_summary' => $row['items_summary'],
				'code'          => $row['code'],
				'discount_text' => $row['discount_text'],
				'used_count'    => (int)$row['used_count'],
				'used_orders'   => $row['used_orders'],
				'date_added'    => $row['date_added'],
				'date_end'      => $row['date_end']
			);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		} else {
			$discount_type = ($this->request->post['module_wishlistdiscounts_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$discount = max(0.01, (float)($this->request->post['module_wishlistdiscounts_discount'] ?? 10));
			if ($discount_type === 'P' && $discount > 100) {
				$this->error['warning'] = $this->language->get('error_percent');
			}
		}

		return !$this->error;
	}

	public function sendDiscount(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$customer_id = (int)($post['customer_id'] ?? 0);

			if ($customer_id <= 0) {
				$json['error'] = $this->language->get('error_customer');
			} else {
				$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));
				$override = array(
					'discount_type' => ($post['discount_type'] ?? $settings['module_wishlistdiscounts_discount_type']) === 'F' ? 'F' : 'P',
					'discount'      => max(0.01, (float)($post['discount'] ?? $settings['module_wishlistdiscounts_discount'])),
					'min_total'     => max(0, (float)($post['min_total'] ?? $settings['module_wishlistdiscounts_min_total'])),
					'valid_days'    => max(1, min(365, (int)($post['valid_days'] ?? $settings['module_wishlistdiscounts_valid_days']))),
					'logged_only'   => (int)$settings['module_wishlistdiscounts_logged_only'],
					'prefix'        => (string)$settings['module_wishlistdiscounts_prefix'],
					'subject'       => trim(html_entity_decode((string)($post['subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'body'          => trim(html_entity_decode((string)($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				);

				if ($override['discount_type'] === 'P' && $override['discount'] > 100) {
					$json['error'] = $this->language->get('error_percent');
				} else {
					$res = $this->dispatchForCustomer($store_id, $customer_id, $settings, $override);
					if (!empty($res['error'])) {
						$json['error'] = $res['error'];
					} else {
						$json['code'] = $res['code'];
						$json['success'] = sprintf($this->language->get('text_sent_single'), $res['code'], $res['email']);
					}
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function sendMass(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$this->model()->syncStoreWishlists($store_id);

			$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));
			$override = array(
				'discount_type' => ($post['discount_type'] ?? $settings['module_wishlistdiscounts_discount_type']) === 'F' ? 'F' : 'P',
				'discount'      => max(0.01, (float)($post['discount'] ?? $settings['module_wishlistdiscounts_discount'])),
				'min_total'     => max(0, (float)($post['min_total'] ?? $settings['module_wishlistdiscounts_min_total'])),
				'valid_days'    => max(1, min(365, (int)($post['valid_days'] ?? $settings['module_wishlistdiscounts_valid_days']))),
				'logged_only'   => (int)$settings['module_wishlistdiscounts_logged_only'],
				'prefix'        => (string)$settings['module_wishlistdiscounts_prefix'],
				'subject'       => trim(html_entity_decode((string)($post['subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'body'          => trim(html_entity_decode((string)($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'))
			);

			$wishlists = $this->model()->getCustomerWishlists($store_id, 'active');
			$sent = 0;
			foreach ($wishlists as $row) {
				$res = $this->dispatchForCustomer($store_id, (int)$row['customer_id'], $settings, $override);
				if (empty($res['error'])) {
					$sent++;
				}
			}

			$json['sent'] = $sent;
			$json['success'] = sprintf($this->language->get('text_sent_mass'), $sent);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	private function dispatchForCustomer(int $store_id, int $customer_id, array $settings, array $override): array {
		$customer = $this->model()->getCustomerWithWishlist($store_id, $customer_id);
		if (!$customer) {
			return array('error' => $this->language->get('error_customer'));
		}

		$currency = (string)$this->config->get('config_currency');
		$discount_text = $override['discount_type'] === 'F'
			? $this->currency->format((float)$override['discount'], $currency, 1.0)
			: rtrim(rtrim(number_format((float)$override['discount'], 2, '.', ''), '0'), '.') . '%';

		$coupon = $this->model()->createWishlistCoupon($store_id, $customer, $override, $discount_text);

		$texts = (array)$settings['module_wishlistdiscounts_text'];
		$lid = (int)$customer['language_id'] ?: (int)$this->config->get('config_language_id');
		$tpl = $texts[$lid] ?? (reset($texts) ?: array());

		$subject_tpl = $override['subject'] !== '' ? $override['subject'] : (string)($tpl['email_subject'] ?? 'Save {discount} on your wishlist items at {store}!');
		$body_tpl = $override['body'] !== '' ? $override['body'] : (string)($tpl['email_body'] ?? "Hi {firstname},\n\nItems:\n{wishlist_items}\n\nCode: {code} ({discount} off, expires {expires}).");

		$store_name = html_entity_decode((string)$this->config->get('config_name'), ENT_QUOTES, 'UTF-8');
		if ($store_id > 0) {
			$this->load->model('setting/store');
			$s = $this->model_setting_store->getStore($store_id);
			if (!empty($s['name'])) {
				$store_name = html_entity_decode((string)$s['name'], ENT_QUOTES, 'UTF-8');
			}
		}

		$min_text = (float)$override['min_total'] > 0
			? $this->currency->format((float)$override['min_total'], $currency, 1.0)
			: $this->language->get('text_no_min');

		$vars = array(
			'{firstname}'      => html_entity_decode((string)$customer['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'       => html_entity_decode((string)$customer['lastname'], ENT_QUOTES, 'UTF-8'),
			'{wishlist_items}' => $customer['items_lines'],
			'{code}'           => $coupon['code'],
			'{discount}'       => $discount_text,
			'{min_total}'      => $min_text,
			'{expires}'        => date((string)$this->language->get('date_format_short'), strtotime($coupon['date_end'])),
			'{store}'          => $store_name
		);

		$subject = strtr($subject_tpl, $vars);
		$plain = strtr($body_tpl, $vars);

		if ($this->config->get('config_mail_engine') && $customer['email'] !== '') {
			$e = function (string $s): string {
				return htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
			};
			$html_vars = array_map($e, $vars);
			$html_vars['{code}'] = '<span style="display:inline-block;padding:8px 14px;border:2px dashed #f6821f;border-radius:6px;font:bold 18px/1.2 Consolas,monospace;letter-spacing:1.5px;color:#111827;">' . $e($coupon['code']) . '</span>';
			$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;max-width:560px;"><p>' . nl2br(strtr($e($body_tpl), $html_vars)) . '</p></div>';

			try {
				$mail = new \Mail((string)$this->config->get('config_mail_engine'));
				$mail->parameter = $this->config->get('config_mail_parameter');
				$mail->smtp_hostname = $this->config->get('config_mail_smtp_hostname');
				$mail->smtp_username = $this->config->get('config_mail_smtp_username');
				$mail->smtp_password = html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8');
				$mail->smtp_port = $this->config->get('config_mail_smtp_port');
				$mail->smtp_timeout = $this->config->get('config_mail_smtp_timeout');

				$mail->setTo((string)$customer['email']);
				$mail->setFrom((string)$this->config->get('config_email'));
				$mail->setSender($store_name);
				$mail->setSubject($subject);
				$mail->setHtml($html);
				$mail->setText($plain);
				$mail->send();
			} catch (\Throwable $e) {
			}
		}

		return array('code' => $coupon['code'], 'email' => $customer['email']);
	}

	public function install(): void {
		$this->model()->ensureTables();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_add');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_delete');

		$this->model_setting_event->addEvent(
			'wishlistdiscounts_add',
			'catalog/model/account/wishlist/addWishlist/after',
			'extension/module/wishlistdiscounts/onAddWishlist',
			1,
			10
		);

		$this->model_setting_event->addEvent(
			'wishlistdiscounts_delete',
			'catalog/model/account/wishlist/deleteWishlist/before',
			'extension/module/wishlistdiscounts/onDeleteWishlist',
			1,
			10
		);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_add');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_delete');
	}
}

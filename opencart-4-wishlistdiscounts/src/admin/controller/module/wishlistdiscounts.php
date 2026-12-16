<?php
namespace Opencart\Admin\Controller\Extension\Wishlistdiscounts\Module;
/**
 * WishlistDiscounts: admin wishlist inspector, archive, personalized & mass
 * coupon mailer, and sent/used coupon redemption tracker.
 */
class Wishlistdiscounts extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/wishlistdiscounts/module/wishlistdiscounts';

	private function model(): object {
		$this->load->model($this->route);

		return $this->model_extension_wishlistdiscounts_module_wishlistdiscounts;
	}

	private function defaults(int $language_id): array {
		return [
			'module_wishlistdiscounts_status'        => 0,
			'module_wishlistdiscounts_discount_type' => 'P',
			'module_wishlistdiscounts_discount'      => 10,
			'module_wishlistdiscounts_min_total'     => 0,
			'module_wishlistdiscounts_valid_days'    => 7,
			'module_wishlistdiscounts_logged_only'   => 1,
			'module_wishlistdiscounts_prefix'        => 'WISH',
			'module_wishlistdiscounts_text'          => [
				$language_id => [
					'email_subject' => 'Save {discount} on your wishlist items at {store}!',
					'email_body'    => "Hi {firstname} {lastname},\n\nItems in your wishlist:\n{wishlist_items}\n\nUse coupon code {code} to get {discount} off (minimum order: {min_total}, valid until {expires}).\n\nShop your wishlist today at {store}!"
				]
			]
		];
	}

	private function getStoreSettings(int $store_id, int $default_lang_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_wishlistdiscounts', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_wishlistdiscounts', 0);
		}

		$data = [];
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
		$store_id = max(0, (int)($this->request->get['store_id'] ?? 0));

		$this->model()->syncStoreWishlists($store_id);

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token . '&store_id=' . $store_id)]
		];

		$data['store_id'] = $store_id;
		$data['stores'] = [['store_id' => 0, 'name' => $this->language->get('text_default_store')]];
		foreach ($this->model_setting_store->getStores() as $store) {
			$data['stores'][] = ['store_id' => (int)$store['store_id'], 'name' => $store['name']];
		}

		$data['store_switch_url'] = html_entity_decode($this->url->link($this->route, $token), ENT_QUOTES, 'UTF-8');
		$data['save'] = $this->url->link($this->route . '.save', $token . '&store_id=' . $store_id);
		$data['send_single_url'] = html_entity_decode($this->url->link($this->route . '.sendDiscount', $token . '&store_id=' . $store_id), ENT_QUOTES, 'UTF-8');
		$data['mass_send_url'] = html_entity_decode($this->url->link($this->route . '.sendMass', $token . '&store_id=' . $store_id), ENT_QUOTES, 'UTF-8');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;

		$default_lang_id = (int)$this->config->get('config_language_id');
		$data += $this->getStoreSettings($store_id, $default_lang_id);

		$fallback = reset($data['module_wishlistdiscounts_text']) ?: [
			'email_subject' => 'Save {discount} on your wishlist items at {store}!',
			'email_body'    => "Hi {firstname},\n\nUse coupon {code} for {discount} off before {expires}."
		];
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($data['module_wishlistdiscounts_text'][$lid])) {
				$data['module_wishlistdiscounts_text'][$lid] = $fallback;
			}
		}

		$data['currency'] = $this->config->get('config_currency');
		$data['wishlists'] = $this->model()->getCustomerWishlists($store_id, 'active', $token);
		$data['archives'] = $this->model()->getCustomerWishlists($store_id, 'archived', $token);

		foreach ($data['wishlists'] as &$w) {
			$w['customer_href'] = $this->url->link('customer/customer.form', $token . '&customer_id=' . (int)$w['customer_id']);
		}
		unset($w);

		foreach ($data['archives'] as &$a) {
			$a['customer_href'] = $this->url->link('customer/customer.form', $token . '&customer_id=' . (int)$a['customer_id']);
		}
		unset($a);

		$tracking = $this->model()->getTrackingStats($store_id);
		$data['summary'] = $tracking['summary'];
		$data['logs'] = [];
		foreach ($tracking['rows'] as $row) {
			$data['logs'][] = [
				'customer_id'   => (int)$row['customer_id'],
				'customer_href' => $this->url->link('customer/customer.form', $token . '&customer_id=' . (int)$row['customer_id']),
				'customer_name' => $row['customer_name'],
				'email'         => $row['email'],
				'items_summary' => $row['items_summary'],
				'code'          => $row['code'],
				'discount_text' => $row['discount_text'],
				'used_count'    => (int)$row['used_count'],
				'used_orders'   => $row['used_orders'],
				'date_added'    => $row['date_added'],
				'date_end'      => $row['date_end']
			];
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$discount_type = ($post['module_wishlistdiscounts_discount_type'] ?? 'P') === 'F' ? 'F' : 'P';
			$discount = max(0.01, (float)($post['module_wishlistdiscounts_discount'] ?? 10));
			if ($discount_type === 'P' && $discount > 100) {
				$json['error'] = $this->language->get('error_percent');
			}
		}

		if (!$json) {
			$prefix = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_wishlistdiscounts_prefix'] ?? 'WISH')));
			if ($prefix === '') {
				$prefix = 'WISH';
			}

			$texts = [];
			foreach ((array)($post['module_wishlistdiscounts_text'] ?? []) as $lid => $row) {
				$texts[(int)$lid] = [
					'email_subject' => trim(html_entity_decode((string)($row['email_subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'email_body'    => trim(html_entity_decode((string)($row['email_body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				];
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_wishlistdiscounts', [
				'module_wishlistdiscounts_status'        => (int)!empty($post['module_wishlistdiscounts_status']),
				'module_wishlistdiscounts_discount_type' => $discount_type,
				'module_wishlistdiscounts_discount'      => $discount,
				'module_wishlistdiscounts_min_total'     => max(0, (float)($post['module_wishlistdiscounts_min_total'] ?? 0)),
				'module_wishlistdiscounts_valid_days'    => max(1, min(365, (int)($post['module_wishlistdiscounts_valid_days'] ?? 7))),
				'module_wishlistdiscounts_logged_only'   => (int)!empty($post['module_wishlistdiscounts_logged_only']),
				'module_wishlistdiscounts_prefix'        => substr($prefix, 0, 10),
				'module_wishlistdiscounts_text'          => $texts
			], $store_id);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function sendDiscount(): void {
		$this->load->language($this->route);

		$json = [];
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
				$override = [
					'discount_type' => ($post['discount_type'] ?? $settings['module_wishlistdiscounts_discount_type']) === 'F' ? 'F' : 'P',
					'discount'      => max(0.01, (float)($post['discount'] ?? $settings['module_wishlistdiscounts_discount'])),
					'min_total'     => max(0, (float)($post['min_total'] ?? $settings['module_wishlistdiscounts_min_total'])),
					'valid_days'    => max(1, min(365, (int)($post['valid_days'] ?? $settings['module_wishlistdiscounts_valid_days']))),
					'logged_only'   => (int)$settings['module_wishlistdiscounts_logged_only'],
					'prefix'        => (string)$settings['module_wishlistdiscounts_prefix'],
					'subject'       => trim(html_entity_decode((string)($post['subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
					'body'          => trim(html_entity_decode((string)($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'))
				];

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

		$json = [];
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$this->model()->syncStoreWishlists($store_id);

			$settings = $this->getStoreSettings($store_id, (int)$this->config->get('config_language_id'));
			$override = [
				'discount_type' => ($post['discount_type'] ?? $settings['module_wishlistdiscounts_discount_type']) === 'F' ? 'F' : 'P',
				'discount'      => max(0.01, (float)($post['discount'] ?? $settings['module_wishlistdiscounts_discount'])),
				'min_total'     => max(0, (float)($post['min_total'] ?? $settings['module_wishlistdiscounts_min_total'])),
				'valid_days'    => max(1, min(365, (int)($post['valid_days'] ?? $settings['module_wishlistdiscounts_valid_days']))),
				'logged_only'   => (int)$settings['module_wishlistdiscounts_logged_only'],
				'prefix'        => (string)$settings['module_wishlistdiscounts_prefix'],
				'subject'       => trim(html_entity_decode((string)($post['subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
				'body'          => trim(html_entity_decode((string)($post['body'] ?? ''), ENT_QUOTES, 'UTF-8'))
			];

			$wishlists = $this->model()->getCustomerWishlists($store_id, 'active', '');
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
			return ['error' => $this->language->get('error_customer')];
		}

		$currency = (string)$this->config->get('config_currency');
		$discount_text = $override['discount_type'] === 'F'
			? $this->currency->format((float)$override['discount'], $currency, 1.0)
			: rtrim(rtrim(number_format((float)$override['discount'], 2, '.', ''), '0'), '.') . '%';

		$coupon = $this->model()->createWishlistCoupon($store_id, $customer, $override, $discount_text);

		$texts = (array)$settings['module_wishlistdiscounts_text'];
		$lid = (int)$customer['language_id'] ?: (int)$this->config->get('config_language_id');
		$tpl = $texts[$lid] ?? (reset($texts) ?: []);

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

		$items_lines = $customer['items_lines'];
		$min_text = (float)$override['min_total'] > 0
			? $this->currency->format((float)$override['min_total'], $currency, 1.0)
			: $this->language->get('text_no_min');

		$vars = [
			'{firstname}'      => html_entity_decode((string)$customer['firstname'], ENT_QUOTES, 'UTF-8'),
			'{lastname}'       => html_entity_decode((string)$customer['lastname'], ENT_QUOTES, 'UTF-8'),
			'{wishlist_items}' => $items_lines,
			'{code}'           => $coupon['code'],
			'{discount}'       => $discount_text,
			'{min_total}'      => $min_text,
			'{expires}'        => date((string)$this->language->get('date_format_short'), strtotime($coupon['date_end'])),
			'{store}'          => $store_name
		];

		$subject = strtr($subject_tpl, $vars);
		$plain = strtr($body_tpl, $vars);

		if ($this->config->get('config_mail_engine') && $customer['email'] !== '') {
			$e = fn(string $s): string => htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
			$html_vars = array_map($e, $vars);
			$html_vars['{code}'] = '<span style="display:inline-block;padding:8px 14px;border:2px dashed #f6821f;border-radius:6px;font:bold 18px/1.2 Consolas,monospace;letter-spacing:1.5px;color:#111827;">' . $e($coupon['code']) . '</span>';
			$html = '<div style="font-family:Arial,Helvetica,sans-serif;font-size:15px;line-height:1.6;color:#1f2937;max-width:560px;"><p>' . nl2br(strtr($e($body_tpl), $html_vars)) . '</p></div>';

			try {
				$option = [
					'parameter'     => $this->config->get('config_mail_parameter'),
					'smtp_hostname' => $this->config->get('config_mail_smtp_hostname'),
					'smtp_username' => $this->config->get('config_mail_smtp_username'),
					'smtp_password' => html_entity_decode((string)$this->config->get('config_mail_smtp_password'), ENT_QUOTES, 'UTF-8'),
					'smtp_port'     => $this->config->get('config_mail_smtp_port'),
					'smtp_timeout'  => $this->config->get('config_mail_smtp_timeout')
				];

				$mail = new \Opencart\System\Library\Mail((string)$this->config->get('config_mail_engine'), $option);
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

		return ['code' => $coupon['code'], 'email' => $customer['email']];
	}

	public function install(): void {
		$this->model()->ensureTables();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_add');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_delete');

		$this->model_setting_event->addEvent([
			'code'        => 'wishlistdiscounts_add',
			'description' => 'WishlistDiscounts: record wishlist item into wishlist archive',
			'trigger'     => 'catalog/model/account/wishlist.addWishlist/after',
			'action'      => 'extension/wishlistdiscounts/module/wishlistdiscounts.onAddWishlist',
			'status'      => 1,
			'sort_order'  => 10
		]);

		$this->model_setting_event->addEvent([
			'code'        => 'wishlistdiscounts_delete',
			'description' => 'WishlistDiscounts: mark removed wishlist item as archived',
			'trigger'     => 'catalog/model/account/wishlist.deleteWishlists/before',
			'action'      => 'extension/wishlistdiscounts/module/wishlistdiscounts.onDeleteWishlist',
			'status'      => 1,
			'sort_order'  => 10
		]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_add');
		$this->model_setting_event->deleteEventByCode('wishlistdiscounts_delete');
	}
}

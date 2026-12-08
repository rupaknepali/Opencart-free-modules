<?php
/**
 * Prime Membership for OpenCart 3.0.x: settings, plans, members and notifications.
 */
class ControllerExtensionModulePrimemember extends Controller {
	private $route = 'extension/module/primemember';

	private function membership() {
		require_once(DIR_SYSTEM . 'library/primemember/membership.php');

		return new \Primemember\Membership($this->registry);
	}

	public function index() {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token, true))
		);

		// Used in JavaScript, so the "&amp;" OpenCart puts in links is decoded.
		$js = function ($route) use ($token) {
			return html_entity_decode($this->url->link($route, $token, true), ENT_QUOTES, 'UTF-8');
		};

		$data['save'] = $js($this->route . '/save');
		$data['members_url'] = $js($this->route . '/members');
		$data['add_member'] = $js($this->route . '/addMember');
		$data['end_member'] = $js($this->route . '/endMember');
		$data['delete_member'] = $js($this->route . '/deleteMember');
		$data['test_message'] = $js($this->route . '/testMessage');
		$data['run_now'] = $js($this->route . '/maintain');
		$data['customer_autocomplete'] = $js('customer/customer/autocomplete');
		$data['product_autocomplete'] = $js('catalog/product/autocomplete');
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['shipping_url'] = $this->url->link('extension/shipping/primemember', $token, true);
		$data['total_url'] = $this->url->link('extension/total/primemember', $token, true);
		$data['coupon_add'] = $this->url->link('marketing/coupon/add', $token, true);

		$membership = $this->membership();

		foreach (array_keys(\Primemember\Membership::DEFAULTS) as $key) {
			$data['module_primemember_' . $key] = $membership->get($key);
		}

		foreach (array('activate_status', 'revoke_status', 'payment_codes', 'coupons', 'channels', 'rules') as $key) {
			$data['module_primemember_' . $key] = (array)$data['module_primemember_' . $key];
		}

		// Complete statuses only: "processing" statuses often include Pending (unpaid bank transfers).
		if (!$data['module_primemember_activate_status']) {
			$data['module_primemember_activate_status'] = (array)$this->config->get('config_complete_status');
		}

		$data['events'] = \Primemember\Membership::EVENTS;

		$data['plans'] = array();

		foreach ($membership->plans() as $plan) {
			$plan['product_href'] = $plan['product_id'] ? $this->url->link('catalog/product/edit', $token . '&product_id=' . $plan['product_id'], true) : '';
			$data['plans'][] = $plan;
		}

		$this->load->model('catalog/product');

		$data['rules'] = array();

		foreach ($data['module_primemember_rules'] as $rule) {
			$products = array();

			if (isset($rule['type']) && $rule['type'] == 'product') {
				foreach ((array)$rule['ids'] as $product_id) {
					$product = $this->model_catalog_product->getProduct((int)$product_id);

					if ($product) {
						$products[] = array('product_id' => (int)$product_id, 'name' => $product['name']);
					}
				}
			}

			$data['rules'][] = array(
				'type'          => isset($rule['type']) ? $rule['type'] : 'all',
				'ids'           => array_map('intval', isset($rule['ids']) ? (array)$rule['ids'] : array()),
				'products'      => $products,
				'discount_type' => isset($rule['discount_type']) ? $rule['discount_type'] : 'P',
				'value'         => isset($rule['value']) ? $rule['value'] : ''
			);
		}

		$this->load->model('catalog/category');

		$data['categories'] = $this->model_catalog_category->getCategories(array('sort' => 'name', 'start' => 0, 'limit' => 1000));

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		// Installed payment methods
		$this->load->model('setting/extension');

		$data['payments'] = array();

		foreach ($this->model_setting_extension->getInstalled('payment') as $code) {
			if (!is_file(DIR_APPLICATION . 'controller/extension/payment/' . $code . '.php')) {
				continue;
			}

			$language = new Language($this->config->get('config_admin_language'));
			$language->load('extension/payment/' . $code);

			$data['payments'][] = array(
				'code'   => $code,
				'name'   => strip_tags((string)$language->get('heading_title')),
				'status' => (bool)$this->config->get('payment_' . $code . '_status')
			);
		}

		$data['shipping_installed'] = in_array('primemember', $this->model_setting_extension->getInstalled('shipping'));
		$data['total_installed'] = in_array('primemember', $this->model_setting_extension->getInstalled('total'));

		$data['coupon_list'] = $this->db->query("SELECT `coupon_id`, `name`, `code`, `status` FROM `" . DB_PREFIX . "coupon` ORDER BY `name`")->rows;

		$data['mail_off'] = !$this->config->get('config_mail_engine');
		$data['page_url'] = $membership->link();
		$data['cron_url'] = $membership->cronUrl();
		$data['currency'] = $this->config->get('config_currency');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$plans = array();

		foreach (isset($post['plan']) ? (array)$post['plan'] : array() as $key => $plan) {
			// Request data arrives HTML-encoded; the plan name is stored as plain text.
			$name = trim(html_entity_decode(isset($plan['name']) ? (string)$plan['name'] : '', ENT_QUOTES, 'UTF-8'));

			if (utf8_strlen($name) < 2 || utf8_strlen($name) > 64) {
				$json['error']['plan-' . $key . '-name'] = $this->language->get('error_plan_name');
			}

			if (empty($plan['duration']) || (int)$plan['duration'] < 1) {
				$json['error']['plan-' . $key . '-duration'] = $this->language->get('error_plan_duration');
			}

			if (!isset($plan['price']) || !is_numeric($plan['price']) || (float)$plan['price'] < 0) {
				$json['error']['plan-' . $key . '-price'] = $this->language->get('error_plan_price');
			}

			$plans[] = array(
				'plan_id'    => isset($plan['plan_id']) ? (int)$plan['plan_id'] : 0,
				'name'       => $name,
				'duration'   => max(1, isset($plan['duration']) ? (int)$plan['duration'] : 1),
				'unit'       => (isset($plan['unit']) && in_array($plan['unit'], array('day', 'month', 'year'))) ? $plan['unit'] : 'month',
				'price'      => isset($plan['price']) ? (float)$plan['price'] : 0,
				'status'     => (int)!empty($plan['status']),
				'sort_order' => isset($plan['sort_order']) ? (int)$plan['sort_order'] : 0
			);
		}

		$rules = array();

		foreach (isset($post['rule']) ? (array)$post['rule'] : array() as $key => $rule) {
			$type = (isset($rule['type']) && in_array($rule['type'], array('all', 'category', 'product'))) ? $rule['type'] : 'all';
			$field = $type == 'category' ? 'cat' : 'prod';
			$ids = array_values(array_unique(array_filter(array_map('intval', isset($rule[$field]) ? (array)$rule[$field] : array()))));
			$discount_type = (isset($rule['discount_type']) && $rule['discount_type'] == 'F') ? 'F' : 'P';
			$value = isset($rule['value']) ? (float)$rule['value'] : 0;

			if ($value <= 0 || ($discount_type == 'P' && $value > 100)) {
				$json['error']['rule-' . $key] = $this->language->get('error_rule_value');
			} elseif ($type != 'all' && !$ids) {
				$json['error']['rule-' . $key] = $this->language->get('error_rule_target');
			}

			$rules[] = array('type' => $type, 'ids' => $type == 'all' ? array() : $ids, 'discount_type' => $discount_type, 'value' => $value);
		}

		$channels = array_values(array_intersect(isset($post['module_primemember_channels']) ? (array)$post['module_primemember_channels'] : array(), array('whatsapp', 'viber')));

		$needs_webhook = (in_array('whatsapp', $channels) && isset($post['module_primemember_whatsapp_provider']) && $post['module_primemember_whatsapp_provider'] == 'webhook') || (in_array('viber', $channels) && isset($post['module_primemember_viber_provider']) && $post['module_primemember_viber_provider'] == 'webhook');

		if ($needs_webhook && !preg_match('~^https?://~i', html_entity_decode(trim(isset($post['module_primemember_webhook_url']) ? $post['module_primemember_webhook_url'] : ''), ENT_QUOTES, 'UTF-8'))) {
			$json['error']['webhook-url'] = $this->language->get('error_webhook');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$setting = array();

			foreach (\Primemember\Membership::DEFAULTS as $key => $default) {
				$value = isset($post['module_primemember_' . $key]) ? $post['module_primemember_' . $key] : (is_array($default) ? array() : '');

				if (is_array($default)) {
					$value = array_values((array)$value);
				} elseif (is_int($default)) {
					$value = (int)$value;
				} else {
					$value = trim((string)$value);
				}

				$setting['module_primemember_' . $key] = $value;
			}

			$intlist = function ($key) use ($post) {
				return array_values(array_map('intval', isset($post[$key]) ? (array)$post[$key] : array()));
			};

			$setting['module_primemember_status'] = (int)!empty($post['module_primemember_status']);
			$setting['module_primemember_reminder_days'] = max(1, min(60, (int)$setting['module_primemember_reminder_days']));
			$setting['module_primemember_activate_status'] = $intlist('module_primemember_activate_status');
			$setting['module_primemember_revoke_status'] = $intlist('module_primemember_revoke_status');
			$setting['module_primemember_coupons'] = $intlist('module_primemember_coupons');
			$setting['module_primemember_payment_codes'] = array_values(preg_replace('/[^a-z0-9_]/', '', isset($post['module_primemember_payment_codes']) ? (array)$post['module_primemember_payment_codes'] : array()));
			$setting['module_primemember_payment_mode'] = (isset($post['module_primemember_payment_mode']) && in_array($post['module_primemember_payment_mode'], array('only', 'additional'))) ? $post['module_primemember_payment_mode'] : '';
			$setting['module_primemember_channels'] = $channels;
			$setting['module_primemember_rules'] = $rules;

			// Internal key, kept across saves: the secret in the cron URL.
			$setting['module_primemember_cron_key'] = $this->membership()->cronKey();

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_primemember', $setting);

			$this->savePlans($plans);

			if ($setting['module_primemember_customer_group_id']) {
				$this->copyTaxRates((int)$setting['module_primemember_customer_group_id']);
			}

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Each plan is sold as a product that doesn't need shipping. The product is created for you
	 * and its name, price and status follow the plan.
	 */
	private function savePlans($plans) {
		$keep = array();

		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		foreach ($plans as $plan) {
			$existing = $plan['plan_id'] ? $this->db->query("SELECT * FROM `" . DB_PREFIX . "primemember_plan` WHERE `plan_id` = '" . (int)$plan['plan_id'] . "'")->row : array();

			$fields = "`name` = '" . $this->db->escape($plan['name']) . "', `duration` = '" . (int)$plan['duration'] . "', `unit` = '" . $this->db->escape($plan['unit']) . "', `price` = '" . (float)$plan['price'] . "', `status` = '" . (int)$plan['status'] . "', `sort_order` = '" . (int)$plan['sort_order'] . "'";

			if ($existing) {
				$plan_id = (int)$existing['plan_id'];
				$product_id = (int)$existing['product_id'];

				$this->db->query("UPDATE `" . DB_PREFIX . "primemember_plan` SET " . $fields . " WHERE `plan_id` = '" . $plan_id . "'");
			} else {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "primemember_plan` SET " . $fields);

				$plan_id = (int)$this->db->getLastId();
				$product_id = 0;
			}

			if (!$product_id || !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "product` WHERE `product_id` = '" . $product_id . "'")->num_rows) {
				// After a reinstall, reuse the plan product the earlier install made (and switched off).
				$query = $this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `model` = '" . $this->db->escape('PRIME-' . $plan_id) . "' AND `shipping` = '0' ORDER BY `product_id` LIMIT 1");

				$product_id = $query->num_rows ? (int)$query->row['product_id'] : $this->createProduct($plan_id, $plan, $languages);

				$this->db->query("UPDATE `" . DB_PREFIX . "primemember_plan` SET `product_id` = '" . $product_id . "' WHERE `plan_id` = '" . $plan_id . "'");
			}

			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$plan['price'] . "', `status` = '" . (int)$plan['status'] . "', `shipping` = '0', `date_modified` = NOW() WHERE `product_id` = '" . $product_id . "'");
			$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET `name` = '" . $this->db->escape($this->productName($plan['name'])) . "' WHERE `product_id` = '" . $product_id . "'");

			$keep[] = $plan_id;
		}

		// Removed plans: switch their product off (old orders still point to it) and delete the plan.
		$query = $this->db->query("SELECT `plan_id`, `product_id` FROM `" . DB_PREFIX . "primemember_plan`" . ($keep ? " WHERE `plan_id` NOT IN (" . implode(',', $keep) . ")" : ''));

		foreach ($query->rows as $row) {
			$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `status` = '0' WHERE `product_id` = '" . (int)$row['product_id'] . "'");
			$this->db->query("DELETE FROM `" . DB_PREFIX . "primemember_plan` WHERE `plan_id` = '" . (int)$row['plan_id'] . "'");
		}

		$this->cache->delete('product');
	}

	/**
	 * Tax rates apply per customer group. A group with no tax rates would let members check out
	 * without tax, so the group gets the default customer group's rates (existing links are kept).
	 */
	private function copyTaxRates($customer_group_id) {
		$default = (int)$this->config->get('config_customer_group_id');

		if ($customer_group_id && $default && $customer_group_id != $default) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "tax_rate_to_customer_group` (`tax_rate_id`, `customer_group_id`) SELECT `tax_rate_id`, '" . (int)$customer_group_id . "' FROM `" . DB_PREFIX . "tax_rate_to_customer_group` WHERE `customer_group_id` = '" . $default . "'");
		}
	}

	private function productName($name) {
		// Product names are stored HTML-encoded, like the admin product form saves them.
		return htmlspecialchars('Prime Membership - ' . $name, ENT_QUOTES, 'UTF-8');
	}

	private function createProduct($plan_id, $plan, $languages) {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "product` SET `model` = '" . $this->db->escape('PRIME-' . $plan_id) . "', `sku` = '', `upc` = '', `ean` = '', `jan` = '', `isbn` = '', `mpn` = '', `location` = '', `quantity` = '100000', `stock_status_id` = '" . (int)$this->config->get('config_stock_status_id') . "', `image` = '', `manufacturer_id` = '0', `shipping` = '0', `price` = '" . (float)$plan['price'] . "', `points` = '0', `tax_class_id` = '0', `date_available` = CURDATE(), `weight` = '0', `weight_class_id` = '" . (int)$this->config->get('config_weight_class_id') . "', `length` = '0', `width` = '0', `height` = '0', `length_class_id` = '" . (int)$this->config->get('config_length_class_id') . "', `subtract` = '0', `minimum` = '1', `sort_order` = '0', `status` = '" . (int)$plan['status'] . "', `viewed` = '0', `date_added` = NOW(), `date_modified` = NOW()");

		$product_id = (int)$this->db->getLastId();
		$name = $this->productName($plan['name']);

		foreach ($languages as $language) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_description` SET `product_id` = '" . $product_id . "', `language_id` = '" . (int)$language['language_id'] . "', `name` = '" . $this->db->escape($name) . "', `description` = '', `tag` = '', `meta_title` = '" . $this->db->escape($name) . "', `meta_description` = '', `meta_keyword` = ''");
		}

		$stores = array_merge(array(0), array_column($this->db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows, 'store_id'));

		foreach ($stores as $store_id) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "product_to_store` SET `product_id` = '" . $product_id . "', `store_id` = '" . (int)$store_id . "'");
		}

		return $product_id;
	}

	/**
	 * Members list (HTML), loaded into the Members tab.
	 */
	public function members() {
		$this->load->language($this->route);

		$token = 'user_token=' . $this->session->data['user_token'];

		$filter = (isset($this->request->get['filter_status']) && in_array($this->request->get['filter_status'], array('active', 'expired', 'cancelled'))) ? $this->request->get['filter_status'] : '';
		$search = isset($this->request->get['filter_name']) ? trim((string)$this->request->get['filter_name']) : '';
		$page = isset($this->request->get['page']) ? max(1, (int)$this->request->get['page']) : 1;
		$limit = 20;

		$where = array();

		if ($filter == 'active') {
			$where[] = "m.`status` = 'active' AND m.`date_end` > NOW()";
		} elseif ($filter) {
			$where[] = "(m.`status` = '" . $this->db->escape($filter) . "'" . ($filter == 'expired' ? " OR (m.`status` = 'active' AND m.`date_end` <= NOW())" : '') . ")";
		}

		if ($search !== '') {
			$like = $this->db->escape('%' . utf8_strtolower($search) . '%');
			$where[] = "(LCASE(CONCAT(c.`firstname`, ' ', c.`lastname`)) LIKE '" . $like . "' OR LCASE(c.`email`) LIKE '" . $like . "')";
		}

		$sql = " FROM `" . DB_PREFIX . "primemember_member` m LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = m.`customer_id`) LEFT JOIN `" . DB_PREFIX . "primemember_plan` p ON (p.`plan_id` = m.`plan_id`) LEFT JOIN `" . DB_PREFIX . "primemember_contact` pc ON (pc.`customer_id` = m.`customer_id`)" . ($where ? " WHERE " . implode(' AND ', $where) : '');

		$total = (int)$this->db->query("SELECT COUNT(*) AS total" . $sql)->row['total'];

		$query = $this->db->query("SELECT m.*, c.`firstname`, c.`lastname`, c.`email`, c.`telephone`, p.`name` AS plan, pc.`channel`, pc.`phone`" . $sql . " ORDER BY m.`date_end` DESC LIMIT " . (($page - 1) * $limit) . ", " . $limit);

		$data['members'] = array();

		foreach ($query->rows as $row) {
			$active = $row['status'] == 'active' && strtotime($row['date_end']) > time();

			$data['members'][] = array(
				'customer_id' => (int)$row['customer_id'],
				'name'        => trim($row['firstname'] . ' ' . $row['lastname']) ? trim($row['firstname'] . ' ' . $row['lastname']) : '#' . $row['customer_id'],
				'email'       => $row['email'],
				'href'        => $this->url->link('customer/customer/edit', $token . '&customer_id=' . $row['customer_id'], true),
				'plan'        => $row['plan'] ? $row['plan'] : $this->language->get('text_custom'),
				'date_start'  => date($this->language->get('date_format_short'), strtotime($row['date_start'])),
				'date_end'    => date($this->language->get('date_format_short'), strtotime($row['date_end'])),
				'days_left'   => $active ? (int)ceil((strtotime($row['date_end']) - time()) / 86400) : 0,
				'active'      => $active,
				'status'      => $this->language->get('text_status_' . ($active ? 'active' : ($row['status'] == 'cancelled' ? 'cancelled' : 'expired'))),
				'channel'     => $row['channel'] ? ($row['channel'] == 'whatsapp' ? 'WhatsApp' : ucfirst($row['channel'])) . ' ' . ($row['phone'] ? $row['phone'] : $row['telephone']) : $this->language->get('text_email_only'),
				'order_href'  => $row['order_id'] ? $this->url->link('sale/order/info', $token . '&order_id=' . $row['order_id'], true) : '',
				'order_id'    => (int)$row['order_id']
			);
		}

		$pagination = new Pagination();
		$pagination->total = $total;
		$pagination->page = $page;
		$pagination->limit = $limit;
		$pagination->url = $this->url->link($this->route . '/members', $token . '&filter_status=' . $filter . '&filter_name=' . urlencode($search) . '&page={page}', true);

		$data['pagination'] = $pagination->render();
		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit));

		$data['history'] = array();

		$query = $this->db->query("SELECT h.*, c.`firstname`, c.`lastname` FROM `" . DB_PREFIX . "primemember_history` h LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = h.`customer_id`) ORDER BY h.`history_id` DESC LIMIT 15");

		foreach ($query->rows as $row) {
			$label = $this->language->get('text_event_' . $row['event']);

			$data['history'][] = array(
				'name'       => trim($row['firstname'] . ' ' . $row['lastname']),
				'event'      => $label != 'text_event_' . $row['event'] ? $label : $row['event'],
				'note'       => $row['note'],
				'order_id'   => (int)$row['order_id'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($row['date_added']))
			);
		}

		$this->response->setOutput($this->load->view('extension/module/primemember_members', $data));
	}

	/**
	 * Admin adds a registered customer to Prime (or extends their membership).
	 */
	public function addMember() {
		$this->load->language($this->route);

		$json = array();

		$customer_id = isset($this->request->post['customer_id']) ? (int)$this->request->post['customer_id'] : 0;
		$plan_id = isset($this->request->post['plan_id']) ? (int)$this->request->post['plan_id'] : 0;
		$days = isset($this->request->post['days']) ? max(0, (int)$this->request->post['days']) : 0;

		$membership = $this->membership();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . $customer_id . "'")->num_rows) {
			$json['error'] = $this->language->get('error_customer');
		} elseif (!$days && !$membership->plan($plan_id)) {
			$json['error'] = $this->language->get('error_plan');
		}

		if (!$json) {
			$result = $membership->activate($customer_id, $plan_id, 1, 0, !empty($this->request->post['notify']), $days, 'Added by ' . $this->user->getUserName());

			if ($result) {
				$json['success'] = sprintf($this->language->get('text_member_' . $result['event']), date($this->language->get('date_format_short'), strtotime($result['date_end'])));
			} else {
				$json['error'] = $this->language->get('error_plan');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function endMember() {
		$this->load->language($this->route);

		$json = array();

		$customer_id = isset($this->request->get['customer_id']) ? (int)$this->request->get['customer_id'] : 0;

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ($this->membership()->end($customer_id, 'cancelled', !empty($this->request->get['notify']))) {
			$json['success'] = $this->language->get('text_member_ended');
		} else {
			$json['error'] = $this->language->get('error_not_active');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteMember() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$customer_id = isset($this->request->get['customer_id']) ? (int)$this->request->get['customer_id'] : 0;

			// Silently end it first, so the customer leaves the Prime group.
			$this->membership()->end($customer_id, 'cancelled', false);

			$this->db->query("DELETE FROM `" . DB_PREFIX . "primemember_member` WHERE `customer_id` = '" . $customer_id . "'");

			$json['success'] = $this->language->get('text_member_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function testMessage() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$channel = (isset($this->request->post['channel']) && $this->request->post['channel'] == 'viber') ? 'viber' : 'whatsapp';
			$phone = isset($this->request->post['phone']) ? (string)$this->request->post['phone'] : '';

			$membership = $this->membership();

			$result = $membership->messenger()->send($channel, $phone, sprintf($this->language->get('text_test_body'), $membership->storeName()));

			if ($result['ok']) {
				$json['success'] = sprintf($this->language->get('text_test_sent'), $result['info']);
			} else {
				$json['error'] = sprintf($this->language->get('error_test'), $result['info']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function maintain() {
		$this->load->language($this->route);

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$result = $this->membership()->maintain();

			$json['success'] = sprintf($this->language->get('text_maintained'), $result['reminded'], $result['expired']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install() {
		if (!$this->user->hasPermission('modify', 'marketplace/extension')) {
			return;
		}

		$membership = $this->membership();
		$membership->install();

		// "Prime Members" customer group (reused if it already exists).
		$group = $this->db->query("SELECT `customer_group_id` FROM `" . DB_PREFIX . "customer_group_description` WHERE `name` = 'Prime Members' LIMIT 1")->row;

		if ($group) {
			$group_id = (int)$group['customer_group_id'];
		} else {
			$this->load->model('customer/customer_group');
			$this->load->model('localisation/language');

			$description = array();

			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$description[$language['language_id']] = array('name' => 'Prime Members', 'description' => 'Customers with an active Prime membership (managed by the Prime Membership extension).');
			}

			$group_id = $this->model_customer_customer_group->addCustomerGroup(array('approval' => 0, 'sort_order' => 9, 'customer_group_description' => $description));
		}

		$this->copyTaxRates($group_id);

		$this->load->model('setting/setting');

		// Moving members into the group is opt-in: specials and discounts set for the Default group
		// don't apply to another group.
		if (!$this->model_setting_setting->getSetting('module_primemember')) {
			$this->model_setting_setting->editSetting('module_primemember', array('module_primemember_status' => 0, 'module_primemember_customer_group_id' => 0, 'module_primemember_cron_key' => $membership->cronKey()));
		}

		if (!$membership->plans()) {
			$this->savePlans(array(
				array('plan_id' => 0, 'name' => '1 month', 'duration' => 1, 'unit' => 'month', 'price' => 9.99, 'status' => 1, 'sort_order' => 1),
				array('plan_id' => 0, 'name' => '3 months', 'duration' => 3, 'unit' => 'month', 'price' => 24.99, 'status' => 1, 'sort_order' => 2),
				array('plan_id' => 0, 'name' => '1 year', 'duration' => 1, 'unit' => 'year', 'price' => 89.99, 'status' => 1, 'sort_order' => 3)
			));
		}

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('primemember');

		$events = array(
			'catalog/controller/common/header/before'                  => 'header',
			'catalog/model/checkout/order/addOrderHistory/before'      => 'orderBefore',
			'catalog/model/checkout/order/addOrderHistory/after'       => 'orderAfter',
			'catalog/model/extension/payment/*/getMethod/after'        => 'payment',
			'catalog/model/extension/shipping/*/getQuote/after'        => 'shipping',
			'catalog/model/extension/total/coupon/getCoupon/after'     => 'coupon',
			'catalog/model/account/customer/addCustomer/after'         => 'register',
			'catalog/view/account/register/after'                      => 'registerForm',
			'catalog/view/account/account/after'                       => 'account',
			'catalog/view/product/product/after'                       => 'product',
			'catalog/view/checkout/cart/after'                         => 'cart',
			'catalog/controller/checkout/checkout/before'              => 'checkout'
		);

		foreach ($events as $trigger => $method) {
			$this->model_setting_event->addEvent('primemember', $trigger, 'extension/event/primemember/' . $method);
		}

		// The Prime shipping method and the Prime discount order total come in the same package.
		$this->load->model('setting/extension');
		$this->load->model('user/user_group');

		foreach (array('shipping' => array('shipping_primemember_status' => 1, 'shipping_primemember_sort_order' => 0, 'shipping_primemember_title' => 'Prime member shipping', 'shipping_primemember_rates' => array(array('min' => 50, 'cost' => 0))), 'total' => array('total_primemember_status' => 1, 'total_primemember_sort_order' => 2, 'total_primemember_title' => 'Prime member discount')) as $type => $defaults) {
			if (!in_array('primemember', $this->model_setting_extension->getInstalled($type))) {
				$this->model_setting_extension->install($type, 'primemember');
			}

			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/' . $type . '/primemember');
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/' . $type . '/primemember');

			if (!$this->model_setting_setting->getSetting($type . '_primemember')) {
				$this->model_setting_setting->editSetting($type . '_primemember', $defaults);
			}
		}
	}

	public function uninstall() {
		if (!$this->user->hasPermission('modify', 'marketplace/extension')) {
			return;
		}

		$this->membership()->uninstall();

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('primemember');

		$this->load->model('setting/setting');
		$this->model_setting_setting->deleteSetting('module_primemember');

		$this->load->model('setting/extension');
		$this->load->model('user/user_group');

		// Also removes their settings. The "Prime Members" customer group stays.
		foreach (array('shipping', 'total') as $type) {
			$this->model_setting_extension->uninstall($type, 'primemember');
			$this->model_user_user_group->removePermissions('extension/' . $type . '/primemember');
		}
	}
}

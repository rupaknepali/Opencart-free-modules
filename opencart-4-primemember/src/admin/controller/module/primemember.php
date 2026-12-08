<?php
namespace Opencart\Admin\Controller\Extension\Primemember\Module;
use Opencart\System\Library\Extension\Primemember\Membership;
use Opencart\System\Library\Extension\Primemember\Messenger;
/**
 * Prime Membership: settings, plans, members and notifications.
 */
class Primemember extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/primemember/module/primemember';

	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			['text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token)],
			['text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module')],
			['text' => $this->language->get('heading_title'), 'href' => $this->url->link($this->route, $token)]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['members_url'] = $this->url->link($this->route . '.members', $token);
		$data['add_member'] = $this->url->link($this->route . '.addMember', $token);
		$data['end_member'] = $this->url->link($this->route . '.endMember', $token);
		$data['delete_member'] = $this->url->link($this->route . '.deleteMember', $token);
		$data['test_message'] = $this->url->link($this->route . '.testMessage', $token);
		$data['run_now'] = $this->url->link($this->route . '.maintain', $token);
		$data['shipping_url'] = $this->url->link('extension/primemember/shipping/primemember', $token);
		$data['total_url'] = $this->url->link('extension/primemember/total/primemember', $token);
		$data['customer_autocomplete'] = $this->url->link('customer/customer.autocomplete', $token);
		$data['product_autocomplete'] = $this->url->link('catalog/product.autocomplete', $token);
		$data['user_token'] = $this->session->data['user_token'];

		// These are used in JavaScript, where an HTML-encoded "&amp;" would break the query string.
		foreach (['members_url', 'add_member', 'end_member', 'delete_member', 'test_message', 'run_now', 'customer_autocomplete', 'product_autocomplete'] as $key) {
			$data[$key] = html_entity_decode($data[$key], ENT_QUOTES, 'UTF-8');
		}

		$membership = new Membership($this->registry);

		foreach (array_keys(Membership::DEFAULTS) as $key) {
			$data['module_primemember_' . $key] = $membership->get($key);
		}

		foreach (['activate_status', 'revoke_status', 'payment_codes', 'coupons', 'channels', 'rules'] as $key) {
			$data['module_primemember_' . $key] = (array)$data['module_primemember_' . $key];
		}

		if (!$data['module_primemember_activate_status']) {
			// Complete statuses only: "processing" statuses often include Pending (unpaid bank transfers).
			$data['module_primemember_activate_status'] = (array)$this->config->get('config_complete_status');
		}

		$data['events'] = Membership::EVENTS;

		// Plans
		$data['plans'] = [];

		foreach ($membership->plans() as $plan) {
			$plan['product_href'] = $plan['product_id'] ? $this->url->link('catalog/product.form', $token . '&product_id=' . $plan['product_id']) : '';
			$data['plans'][] = $plan;
		}

		// Discount rules: product names for the chosen products.
		$this->load->model('catalog/product');

		$data['rules'] = [];

		foreach ($data['module_primemember_rules'] as $rule) {
			$products = [];

			if (($rule['type'] ?? '') == 'product') {
				foreach ((array)($rule['ids'] ?? []) as $product_id) {
					$product = $this->model_catalog_product->getProduct((int)$product_id);

					if ($product) {
						$products[] = ['product_id' => (int)$product_id, 'name' => $product['name']];
					}
				}
			}

			$data['rules'][] = [
				'type'          => $rule['type'] ?? 'all',
				'ids'           => array_map('intval', (array)($rule['ids'] ?? [])),
				'products'      => $products,
				'discount_type' => $rule['discount_type'] ?? 'P',
				'value'         => $rule['value'] ?? ''
			];
		}

		$this->load->model('catalog/category');

		$data['categories'] = $this->model_catalog_category->getCategories(['sort' => 'name', 'start' => 0, 'limit' => 1000]);

		$this->load->model('customer/customer_group');

		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$this->load->model('localisation/order_status');

		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();

		// Installed payment methods
		$this->load->model('setting/extension');

		$data['payments'] = [];

		foreach ($this->model_setting_extension->getExtensionsByType('payment') as $extension) {
			$this->load->language('extension/' . $extension['extension'] . '/payment/' . $extension['code'], 'pm_' . $extension['code']);

			$data['payments'][] = [
				'code'   => $extension['code'],
				'name'   => strip_tags((string)$this->language->get('pm_' . $extension['code'] . '_heading_title')),
				'status' => (bool)$this->config->get('payment_' . $extension['code'] . '_status')
			];
		}

		$data['shipping_installed'] = (bool)$this->model_setting_extension->getExtensionByCode('shipping', 'primemember');
		$data['total_installed'] = (bool)$this->model_setting_extension->getExtensionByCode('total', 'primemember');

		$data['coupon_list'] = $this->db->query("SELECT `coupon_id`, `name`, `code`, `status`, `logged` FROM `" . DB_PREFIX . "coupon` ORDER BY `name`")->rows;
		$data['coupon_add'] = $this->url->link('marketing/coupon.form', $token);

		$data['mail_off'] = !$this->config->get('config_mail_engine');
		$data['page_url'] = $membership->link();
		$data['currency'] = $this->config->get('config_currency');

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		// Plans
		$plans = [];

		foreach ((array)($post['plan'] ?? []) as $key => $plan) {
			// Request data arrives HTML-encoded; the plan name is stored as plain text.
			$name = trim(html_entity_decode((string)($plan['name'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if (oc_strlen($name) < 2 || oc_strlen($name) > 64) {
				$json['error']['plan-' . $key . '-name'] = $this->language->get('error_plan_name');
			}

			if ((int)($plan['duration'] ?? 0) < 1) {
				$json['error']['plan-' . $key . '-duration'] = $this->language->get('error_plan_duration');
			}

			if ((float)($plan['price'] ?? -1) < 0 || !is_numeric($plan['price'] ?? '')) {
				$json['error']['plan-' . $key . '-price'] = $this->language->get('error_plan_price');
			}

			$plans[] = [
				'plan_id'    => (int)($plan['plan_id'] ?? 0),
				'name'       => $name,
				'duration'   => max(1, (int)($plan['duration'] ?? 1)),
				'unit'       => in_array($plan['unit'] ?? '', ['day', 'month', 'year']) ? $plan['unit'] : 'month',
				'price'      => (float)($plan['price'] ?? 0),
				'status'     => (int)!empty($plan['status']),
				'sort_order' => (int)($plan['sort_order'] ?? 0)
			];
		}

		// Discount rules
		$rules = [];

		foreach ((array)($post['rule'] ?? []) as $key => $rule) {
			$type = in_array($rule['type'] ?? '', ['all', 'category', 'product']) ? $rule['type'] : 'all';
			$ids = array_values(array_unique(array_filter(array_map('intval', (array)($rule[$type == 'category' ? 'cat' : 'prod'] ?? [])))));
			$discount_type = ($rule['discount_type'] ?? 'P') == 'F' ? 'F' : 'P';
			$value = (float)($rule['value'] ?? 0);

			if ($value <= 0 || ($discount_type == 'P' && $value > 100)) {
				$json['error']['rule-' . $key] = $this->language->get('error_rule_value');
			} elseif ($type != 'all' && !$ids) {
				$json['error']['rule-' . $key] = $this->language->get('error_rule_target');
			}

			$rules[] = ['type' => $type, 'ids' => $type == 'all' ? [] : $ids, 'discount_type' => $discount_type, 'value' => $value];
		}

		$channels = array_values(array_intersect((array)($post['module_primemember_channels'] ?? []), ['whatsapp', 'viber']));

		if (in_array('whatsapp', $channels) && ($post['module_primemember_whatsapp_provider'] ?? '') == 'webhook' || in_array('viber', $channels) && ($post['module_primemember_viber_provider'] ?? '') == 'webhook') {
			if (!preg_match('~^https?://~i', html_entity_decode(trim((string)($post['module_primemember_webhook_url'] ?? '')), ENT_QUOTES, 'UTF-8'))) {
				$json['error']['webhook-url'] = $this->language->get('error_webhook');
			}
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$setting = [];

			foreach (Membership::DEFAULTS as $key => $default) {
				$value = $post['module_primemember_' . $key] ?? (is_array($default) ? [] : '');

				if (is_array($default)) {
					$value = array_values((array)$value);
				} elseif (is_int($default)) {
					$value = (int)$value;
				} else {
					$value = trim((string)$value);
				}

				$setting['module_primemember_' . $key] = $value;
			}

			$setting['module_primemember_status'] = (int)!empty($post['module_primemember_status']);
			$setting['module_primemember_reminder_days'] = max(1, min(60, (int)$setting['module_primemember_reminder_days']));
			$setting['module_primemember_activate_status'] = array_values(array_map('intval', (array)($post['module_primemember_activate_status'] ?? [])));
			$setting['module_primemember_revoke_status'] = array_values(array_map('intval', (array)($post['module_primemember_revoke_status'] ?? [])));
			$setting['module_primemember_coupons'] = array_values(array_map('intval', (array)($post['module_primemember_coupons'] ?? [])));
			$setting['module_primemember_payment_codes'] = array_values(preg_replace('/[^a-z0-9_]/', '', (array)($post['module_primemember_payment_codes'] ?? [])));
			$setting['module_primemember_payment_mode'] = in_array($post['module_primemember_payment_mode'] ?? '', ['only', 'additional']) ? $post['module_primemember_payment_mode'] : '';
			$setting['module_primemember_channels'] = $channels;
			$setting['module_primemember_rules'] = $rules;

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
	private function savePlans(array $plans): void {
		$keep = [];

		$this->load->model('localisation/language');

		$languages = $this->model_localisation_language->getLanguages();

		foreach ($plans as $plan) {
			$existing = $plan['plan_id'] ? $this->db->query("SELECT * FROM `" . DB_PREFIX . "primemember_plan` WHERE `plan_id` = '" . (int)$plan['plan_id'] . "'")->row : [];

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
				$product_id = (int)($this->db->query("SELECT `product_id` FROM `" . DB_PREFIX . "product` WHERE `model` = '" . $this->db->escape('PRIME-' . $plan_id) . "' AND `shipping` = '0' ORDER BY `product_id` LIMIT 1")->row['product_id'] ?? 0);

				if ($product_id) {
					$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$plan['price'] . "', `status` = '" . (int)$plan['status'] . "', `date_modified` = NOW() WHERE `product_id` = '" . $product_id . "'");
					$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET `name` = '" . $this->db->escape($this->productName($plan['name'])) . "' WHERE `product_id` = '" . $product_id . "'");
				} else {
					$product_id = $this->createProduct($plan_id, $plan, $languages);
				}

				$this->db->query("UPDATE `" . DB_PREFIX . "primemember_plan` SET `product_id` = '" . $product_id . "' WHERE `plan_id` = '" . $plan_id . "'");
			} else {
				$this->db->query("UPDATE `" . DB_PREFIX . "product` SET `price` = '" . (float)$plan['price'] . "', `status` = '" . (int)$plan['status'] . "', `shipping` = '0', `date_modified` = NOW() WHERE `product_id` = '" . $product_id . "'");
				$this->db->query("UPDATE `" . DB_PREFIX . "product_description` SET `name` = '" . $this->db->escape($this->productName($plan['name'])) . "' WHERE `product_id` = '" . $product_id . "'");
			}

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
	private function copyTaxRates(int $customer_group_id): void {
		$default = (int)$this->config->get('config_customer_group_id');

		if ($customer_group_id && $default && $customer_group_id != $default) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "tax_rate_to_customer_group` (`tax_rate_id`, `customer_group_id`) SELECT `tax_rate_id`, '" . $customer_group_id . "' FROM `" . DB_PREFIX . "tax_rate_to_customer_group` WHERE `customer_group_id` = '" . $default . "'");
		}
	}

	private function productName(string $name): string {
		// Product names are stored HTML-encoded, like the admin product form saves them.
		return htmlspecialchars('Prime Membership - ' . $name, ENT_QUOTES, 'UTF-8');
	}

	private function createProduct(int $plan_id, array $plan, array $languages): int {
		$this->db->query("INSERT INTO `" . DB_PREFIX . "product` SET `master_id` = '0', `model` = '" . $this->db->escape('PRIME-' . $plan_id) . "', `location` = '', `variant` = '', `override` = '', `quantity` = '100000', `stock_status_id` = '" . (int)$this->config->get('config_stock_status_id') . "', `image` = '', `manufacturer_id` = '0', `shipping` = '0', `price` = '" . (float)$plan['price'] . "', `points` = '0', `tax_class_id` = '0', `date_available` = CURDATE(), `weight` = '0', `weight_class_id` = '" . (int)$this->config->get('config_weight_class_id') . "', `length` = '0', `width` = '0', `height` = '0', `length_class_id` = '" . (int)$this->config->get('config_length_class_id') . "', `subtract` = '0', `minimum` = '1', `rating` = '0', `sort_order` = '0', `status` = '" . (int)$plan['status'] . "', `date_added` = NOW(), `date_modified` = NOW()");

		$product_id = (int)$this->db->getLastId();
		$name = $this->productName($plan['name']);

		foreach ($languages as $language) {
			$this->db->query("INSERT INTO `" . DB_PREFIX . "product_description` SET `product_id` = '" . $product_id . "', `language_id` = '" . (int)$language['language_id'] . "', `name` = '" . $this->db->escape($name) . "', `description` = '', `tag` = '', `meta_title` = '" . $this->db->escape($name) . "', `meta_description` = '', `meta_keyword` = ''");
		}

		$stores = array_merge([0], array_column($this->db->query("SELECT `store_id` FROM `" . DB_PREFIX . "store`")->rows, 'store_id'));

		foreach ($stores as $store_id) {
			$this->db->query("INSERT IGNORE INTO `" . DB_PREFIX . "product_to_store` SET `product_id` = '" . $product_id . "', `store_id` = '" . (int)$store_id . "'");
		}

		return $product_id;
	}

	/**
	 * Members list (HTML), loaded into the Members tab.
	 */
	public function members(): void {
		$this->load->language($this->route);

		$token = 'user_token=' . $this->session->data['user_token'];

		$filter = in_array($this->request->get['filter_status'] ?? '', ['active', 'expired', 'cancelled']) ? $this->request->get['filter_status'] : '';
		$search = trim((string)($this->request->get['filter_name'] ?? ''));
		$page = max(1, (int)($this->request->get['page'] ?? 1));
		$limit = 20;

		$where = [];

		if ($filter == 'active') {
			$where[] = "m.`status` = 'active' AND m.`date_end` > NOW()";
		} elseif ($filter) {
			$where[] = "(m.`status` = '" . $this->db->escape($filter) . "'" . ($filter == 'expired' ? " OR (m.`status` = 'active' AND m.`date_end` <= NOW())" : '') . ")";
		}

		if ($search !== '') {
			$like = $this->db->escape('%' . oc_strtolower($search) . '%');
			$where[] = "(LCASE(CONCAT(c.`firstname`, ' ', c.`lastname`)) LIKE '" . $like . "' OR LCASE(c.`email`) LIKE '" . $like . "')";
		}

		$sql = " FROM `" . DB_PREFIX . "primemember_member` m LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = m.`customer_id`) LEFT JOIN `" . DB_PREFIX . "primemember_plan` p ON (p.`plan_id` = m.`plan_id`) LEFT JOIN `" . DB_PREFIX . "primemember_contact` pc ON (pc.`customer_id` = m.`customer_id`)" . ($where ? " WHERE " . implode(' AND ', $where) : '');

		$total = (int)$this->db->query("SELECT COUNT(*) AS total" . $sql)->row['total'];

		$query = $this->db->query("SELECT m.*, c.`firstname`, c.`lastname`, c.`email`, c.`telephone`, p.`name` AS plan, pc.`channel`, pc.`phone`" . $sql . " ORDER BY m.`date_end` DESC LIMIT " . (($page - 1) * $limit) . ", " . $limit);

		$data['members'] = [];

		foreach ($query->rows as $row) {
			$active = $row['status'] == 'active' && strtotime($row['date_end']) > time();

			$data['members'][] = [
				'customer_id' => (int)$row['customer_id'],
				'name'        => trim($row['firstname'] . ' ' . $row['lastname']) ?: '#' . $row['customer_id'],
				'email'       => $row['email'],
				'href'        => $this->url->link('customer/customer.form', $token . '&customer_id=' . $row['customer_id']),
				'plan'        => $row['plan'] ?: $this->language->get('text_custom'),
				'date_start'  => date($this->language->get('date_format_short'), strtotime($row['date_start'])),
				'date_end'    => date($this->language->get('date_format_short'), strtotime($row['date_end'])),
				'days_left'   => $active ? (int)ceil((strtotime($row['date_end']) - time()) / 86400) : 0,
				'active'      => $active,
				'status'      => $this->language->get('text_status_' . ($active ? 'active' : ($row['status'] == 'cancelled' ? 'cancelled' : 'expired'))),
				'channel'     => $row['channel'] ? ($row['channel'] == 'whatsapp' ? 'WhatsApp' : ucfirst($row['channel'])) . ' ' . ($row['phone'] ?: $row['telephone']) : $this->language->get('text_email_only'),
				'order_href'  => $row['order_id'] ? $this->url->link('sale/order.info', $token . '&order_id=' . $row['order_id']) : '',
				'order_id'    => (int)$row['order_id']
			];
		}

		$data['pagination'] = $this->load->controller('common/pagination', [
			'total' => $total,
			'page'  => $page,
			'limit' => $limit,
			'url'   => $this->url->link($this->route . '.members', $token . '&filter_status=' . $filter . '&filter_name=' . urlencode($search) . '&page={page}')
		]);

		$data['results'] = sprintf($this->language->get('text_pagination'), $total ? (($page - 1) * $limit) + 1 : 0, ((($page - 1) * $limit) > ($total - $limit)) ? $total : ((($page - 1) * $limit) + $limit), $total, ceil($total / $limit));

		// Recent activity
		$data['history'] = [];

		$query = $this->db->query("SELECT h.*, c.`firstname`, c.`lastname` FROM `" . DB_PREFIX . "primemember_history` h LEFT JOIN `" . DB_PREFIX . "customer` c ON (c.`customer_id` = h.`customer_id`) ORDER BY h.`history_id` DESC LIMIT 15");

		foreach ($query->rows as $row) {
			$data['history'][] = [
				'name'       => trim($row['firstname'] . ' ' . $row['lastname']),
				'event'      => $this->language->get('text_event_' . $row['event']) !== 'text_event_' . $row['event'] ? $this->language->get('text_event_' . $row['event']) : $row['event'],
				'note'       => $row['note'],
				'order_id'   => (int)$row['order_id'],
				'date_added' => date($this->language->get('datetime_format'), strtotime($row['date_added']))
			];
		}

		$this->response->setOutput($this->load->view('extension/primemember/module/primemember_members', $data));
	}

	/**
	 * Admin adds a registered customer to Prime (or extends their membership).
	 */
	public function addMember(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		$customer_id = (int)($this->request->post['customer_id'] ?? 0);
		$plan_id = (int)($this->request->post['plan_id'] ?? 0);
		$days = (int)($this->request->post['days'] ?? 0);

		$membership = new Membership($this->registry);

		if (!$json && !$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "customer` WHERE `customer_id` = '" . $customer_id . "'")->num_rows) {
			$json['error'] = $this->language->get('error_customer');
		}

		if (!$json && !$days && !$membership->plan($plan_id)) {
			$json['error'] = $this->language->get('error_plan');
		}

		if (!$json) {
			$result = $membership->activate($customer_id, $plan_id, 1, 0, !empty($this->request->post['notify']), max(0, $days), 'Added by ' . $this->user->getUserName());

			if ($result) {
				$json['success'] = sprintf($this->language->get('text_member_' . $result['event']), date($this->language->get('date_format_short'), strtotime($result['date_end'])));
			} else {
				$json['error'] = $this->language->get('error_plan');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function endMember(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} elseif ((new Membership($this->registry))->end((int)($this->request->get['customer_id'] ?? 0), 'cancelled', !empty($this->request->get['notify']))) {
			$json['success'] = $this->language->get('text_member_ended');
		} else {
			$json['error'] = $this->language->get('error_not_active');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteMember(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$customer_id = (int)($this->request->get['customer_id'] ?? 0);
			$membership = new Membership($this->registry);

			// Silently end it first, so the customer leaves the Prime group.
			$membership->end($customer_id, 'cancelled', false);

			$this->db->query("DELETE FROM `" . DB_PREFIX . "primemember_member` WHERE `customer_id` = '" . $customer_id . "'");

			$json['success'] = $this->language->get('text_member_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Sends a test message with the saved messaging settings.
	 */
	public function testMessage(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$channel = ($this->request->post['channel'] ?? '') == 'viber' ? 'viber' : 'whatsapp';
			$phone = (string)($this->request->post['phone'] ?? '');

			$membership = new Membership($this->registry);

			$result = (new Messenger($membership))->send($channel, $phone, sprintf($this->language->get('text_test_body'), $membership->storeName()));

			if ($result['ok']) {
				$json['success'] = sprintf($this->language->get('text_test_sent'), $result['info']);
			} else {
				$json['error'] = sprintf($this->language->get('error_test'), $result['info']);
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Sends due reminders and expires ended memberships now.
	 */
	public function maintain(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$result = (new Membership($this->registry))->maintain();

			$json['success'] = sprintf($this->language->get('text_maintained'), $result['reminded'], $result['expired']);
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		$membership = new Membership($this->registry);
		$membership->install();

		// "Prime Members" customer group (reused if it already exists).
		$group = $this->db->query("SELECT `customer_group_id` FROM `" . DB_PREFIX . "customer_group_description` WHERE `name` = 'Prime Members' LIMIT 1")->row;

		if ($group) {
			$group_id = (int)$group['customer_group_id'];
		} else {
			$this->load->model('customer/customer_group');
			$this->load->model('localisation/language');

			$description = [];

			foreach ($this->model_localisation_language->getLanguages() as $language) {
				$description[$language['language_id']] = ['name' => 'Prime Members', 'description' => 'Customers with an active Prime membership (managed by the Prime Membership extension).'];
			}

			$group_id = $this->model_customer_customer_group->addCustomerGroup(['approval' => 0, 'sort_order' => 9, 'customer_group_description' => $description]);
		}

		$this->copyTaxRates($group_id);

		$this->load->model('setting/setting');

		if (!$this->model_setting_setting->getSetting('module_primemember')) {
			// Moving members into the group is opt-in: specials and discounts set for the Default group
			// don't apply to another group. The group is ready with the store's tax rates.
			$this->model_setting_setting->editSetting('module_primemember', ['module_primemember_status' => 0, 'module_primemember_customer_group_id' => 0]);
		}

		// Three starter plans, sold as products.
		if (!$membership->plans()) {
			$this->savePlans([
				['plan_id' => 0, 'name' => '1 month', 'duration' => 1, 'unit' => 'month', 'price' => 9.99, 'status' => 1, 'sort_order' => 1],
				['plan_id' => 0, 'name' => '3 months', 'duration' => 3, 'unit' => 'month', 'price' => 24.99, 'status' => 1, 'sort_order' => 2],
				['plan_id' => 0, 'name' => '1 year', 'duration' => 1, 'unit' => 'year', 'price' => 89.99, 'status' => 1, 'sort_order' => 3]
			]);
		}

		$this->load->model('setting/startup');

		$this->model_setting_startup->deleteStartupByCode('primemember');
		$this->model_setting_startup->addStartup([
			'code'        => 'primemember',
			'description' => 'Prime Membership: expire ended memberships and send reminders',
			'action'      => 'catalog/extension/primemember/event/primemember',
			'status'      => 1,
			'sort_order'  => 0
		]);

		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('primemember');

		$events = [
			'catalog/model/checkout/order.addHistory/before'           => 'orderBefore',
			'catalog/model/checkout/order.addHistory/after'            => 'orderAfter',
			'catalog/model/checkout/payment_method.getMethods/after'   => 'payment',
			'catalog/model/checkout/shipping_method.getMethods/after'  => 'shipping',
			'catalog/model/marketing/coupon.getCoupon/after'           => 'coupon',
			'catalog/model/account/customer.addCustomer/after'         => 'register',
			'catalog/view/account/register/after'                      => 'registerForm',
			'catalog/view/account/account/after'                       => 'account',
			'catalog/view/product/product/after'                       => 'product',
			'catalog/view/checkout/cart/after'                         => 'cart',
			'catalog/controller/checkout/checkout/before'              => 'checkout'
		];

		foreach ($events as $trigger => $method) {
			$this->model_setting_event->addEvent([
				'code'        => 'primemember',
				'description' => 'Prime Membership',
				'trigger'     => $trigger,
				'action'      => 'extension/primemember/event/primemember.' . $method,
				'status'      => 1,
				'sort_order'  => 0
			]);
		}

		$this->load->model('setting/cron');

		$this->model_setting_cron->deleteCronByCode('primemember');
		$this->model_setting_cron->addCron('primemember', 'Prime Membership: reminders before the end date and expiries.', 'hour', 'extension/primemember/cron/primemember', true);

		// A friendly URL for the membership page: /index.php?route=extension/primemember/account/prime
		$this->load->model('localisation/language');

		foreach ($this->model_localisation_language->getLanguages() as $language) {
			if (!$this->db->query("SELECT 1 FROM `" . DB_PREFIX . "seo_url` WHERE `keyword` = 'prime-membership' AND `store_id` = '0' AND `language_id` = '" . (int)$language['language_id'] . "'")->num_rows) {
				$this->db->query("INSERT INTO `" . DB_PREFIX . "seo_url` SET `store_id` = '0', `language_id` = '" . (int)$language['language_id'] . "', `key` = 'route', `value` = 'extension/primemember/account/prime', `keyword` = 'prime-membership', `sort_order` = '0'");
			}
		}

		// The Prime shipping method and the Prime discount order total come in the same package.
		$this->load->model('setting/extension');
		$this->load->model('user/user_group');

		foreach (['shipping' => ['shipping_primemember_status' => 1, 'shipping_primemember_sort_order' => 0], 'total' => ['total_primemember_status' => 1, 'total_primemember_sort_order' => 2]] as $type => $defaults) {
			if (!$this->model_setting_extension->getExtensionByCode($type, 'primemember')) {
				$this->model_setting_extension->install($type, 'primemember', 'primemember');
			}

			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'access', 'extension/primemember/' . $type . '/primemember');
			$this->model_user_user_group->addPermission($this->user->getGroupId(), 'modify', 'extension/primemember/' . $type . '/primemember');

			if (!$this->model_setting_setting->getSetting($type . '_primemember')) {
				if ($type == 'shipping') {
					$defaults['shipping_primemember_rates'] = [['min' => 50, 'cost' => 0]];
				}

				$this->model_setting_setting->editSetting($type . '_primemember', $defaults);
			}
		}
	}

	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		(new Membership($this->registry))->uninstall();

		$this->load->model('setting/startup');
		$this->model_setting_startup->deleteStartupByCode('primemember');

		$this->load->model('setting/event');
		$this->model_setting_event->deleteEventByCode('primemember');

		$this->load->model('setting/cron');
		$this->model_setting_cron->deleteCronByCode('primemember');

		$this->db->query("DELETE FROM `" . DB_PREFIX . "seo_url` WHERE `key` = 'route' AND `value` = 'extension/primemember/account/prime'");

		$this->load->model('setting/extension');

		// Also removes their settings. The "Prime Members" customer group stays.
		foreach (['shipping', 'total'] as $type) {
			$this->model_setting_extension->uninstall($type, 'primemember');
		}
	}
}

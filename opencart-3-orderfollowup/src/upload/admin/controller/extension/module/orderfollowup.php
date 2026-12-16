<?php
/**
 * OrderFollowUp for OpenCart 3.0.5.1: templates, sent email dashboard, unsubscribe log, and cron.
 */
class ControllerExtensionModuleOrderfollowup extends Controller {
	private $error = array();
	private $route = 'extension/module/orderfollowup';

	private function model() {
		$this->load->model($this->route);

		return $this->model_extension_module_orderfollowup;
	}

	private function getStoreSettings(int $store_id): array {
		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_orderfollowup', $store_id);
		if (!$saved && $store_id > 0) {
			$saved = $this->model_setting_setting->getSetting('module_orderfollowup', 0);
		}

		$defaults = array(
			'module_orderfollowup_status'   => 0,
			'module_orderfollowup_cron_key' => ''
		);

		$out = array();
		foreach ($defaults as $k => $v) {
			$out[$k] = array_key_exists($k, $saved) ? $saved[$k] : $v;
		}

		if ($out['module_orderfollowup_cron_key'] === '') {
			$out['module_orderfollowup_cron_key'] = bin2hex(random_bytes(16));
		}

		return $out;
	}

	public function index(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();

		$this->load->model('localisation/language');
		$this->load->model('localisation/order_status');
		$this->load->model('customer/customer_group');
		$this->load->model('setting/store');
		$this->load->model('setting/setting');
		$this->load->model('catalog/product');

		$this->document->setTitle(strip_tags($this->language->get('heading_title')));

		$token = 'user_token=' . $this->session->data['user_token'];
		$store_id = max(0, (int)($this->request->get['store_id'] ?? ($this->request->post['store_id'] ?? 0)));

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;
			$cron_key = preg_replace('/[^A-Za-z0-9]/', '', (string)($post['module_orderfollowup_cron_key'] ?? ''));
			if ($cron_key === '') {
				$cron_key = bin2hex(random_bytes(16));
			}

			$this->model_setting_setting->editSetting('module_orderfollowup', array(
				'module_orderfollowup_status'   => (int)!empty($post['module_orderfollowup_status']),
				'module_orderfollowup_cron_key' => $cron_key
			), $store_id);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link($this->route, $token . '&store_id=' . $store_id, true));
		}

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
		$data['save_template_url'] = html_entity_decode($this->url->link($this->route . '/saveTemplate', $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['delete_template_url'] = html_entity_decode($this->url->link($this->route . '/deleteTemplate', $token, true), ENT_QUOTES, 'UTF-8');
		$data['product_autocomplete'] = html_entity_decode($this->url->link('catalog/product/autocomplete', $token, true), ENT_QUOTES, 'UTF-8');
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);

		$data += $this->getStoreSettings($store_id);

		$cron_base = HTTP_CATALOG;
		if ($store_id > 0) {
			$store_info = $this->model_setting_store->getStore($store_id);
			if ($store_info && !empty($store_info['url'])) {
				$cron_base = $store_info['url'];
			}
		}
		$data['cron_url'] = rtrim($cron_base, '/') . '/index.php?route=extension/module/orderfollowup/cron&key=' . urlencode($data['module_orderfollowup_cron_key']) . '&store_id=' . $store_id;

		$languages = array_values($this->model_localisation_language->getLanguages());
		$data['languages'] = $languages;
		$data['order_statuses'] = $this->model_localisation_order_status->getOrderStatuses();
		$data['customer_groups'] = $this->model_customer_customer_group->getCustomerGroups();

		$templates = $this->model()->getTemplates($store_id);
		foreach ($templates as &$tpl) {
			$tpl['products_info'] = array();
			foreach ($tpl['product_ids'] as $pid) {
				$p = $this->model_catalog_product->getProduct((int)$pid);
				if ($p) {
					$tpl['products_info'][] = array('product_id' => (int)$p['product_id'], 'name' => $p['name']);
				}
			}
		}
		unset($tpl);

		$edit_id = (int)($this->request->get['template_id'] ?? 0);
		$editing = null;
		foreach ($templates as $t) {
			if ((int)$t['template_id'] === $edit_id) {
				$editing = $t;
				break;
			}
		}

		$default_lang_id = (int)$this->config->get('config_language_id');
		if (!$editing) {
			$complete = (array)$this->config->get('config_complete_status');
			$editing = array(
				'template_id'        => 0,
				'name'               => '',
				'order_status_id'    => (int)($complete[0] ?? 5),
				'delay_hours'        => 24,
				'customer_group_ids' => array(),
				'product_ids'        => array(),
				'products_info'      => array(),
				'discount_type'      => 'none',
				'discount'           => 10,
				'min_total'          => 0,
				'valid_days'         => 7,
				'status'             => 1,
				'descriptions'       => array(
					$default_lang_id => array(
						'subject' => 'Thank you for your order #{order_id}, {firstname}!',
						'message' => "Hi {firstname} {lastname},\n\nThank you for ordering from {store}! Your order #{order_id} ({total}) is now complete.\n\n{coupon_block}\n\nBest regards,\n{store}"
					)
				)
			);
		}

		$fallback_desc = reset($editing['descriptions']) ?: array(
			'subject' => 'Thank you for your order #{order_id}, {firstname}!',
			'message' => "Hi {firstname},\n\nThank you for shopping at {store}!"
		);
		foreach ($languages as $lang) {
			$lid = (int)$lang['language_id'];
			if (empty($editing['descriptions'][$lid])) {
				$editing['descriptions'][$lid] = $fallback_desc;
			}
		}

		$data['templates'] = $templates;
		$data['editing'] = $editing;
		$data['edit_base_url'] = html_entity_decode($this->url->link($this->route, $token . '&store_id=' . $store_id, true), ENT_QUOTES, 'UTF-8');
		$data['logs'] = $this->model()->getLogs($store_id);
		$data['unsubscribes'] = $this->model()->getUnsubscribes($store_id);

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	protected function validate(): bool {
		if (!$this->user->hasPermission('modify', $this->route)) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		return !$this->error;
	}

	public function saveTemplate(): void {
		$this->load->language($this->route);
		$this->model()->ensureTables();

		$json = array();

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$post = $this->request->post;
			$store_id = max(0, (int)($this->request->get['store_id'] ?? ($post['store_id'] ?? 0)));
			$name = trim(html_entity_decode((string)($post['name'] ?? ''), ENT_QUOTES, 'UTF-8'));

			if ($name === '') {
				$json['error'] = $this->language->get('error_template_name');
			} else {
				$discount_type = in_array($post['discount_type'] ?? '', array('none', 'P', 'F'), true) ? $post['discount_type'] : 'none';
				$discount = max(0, (float)($post['discount'] ?? 0));
				if ($discount_type === 'P' && $discount > 100) {
					$discount = 100;
				}

				$descriptions = array();
				foreach ((array)($post['descriptions'] ?? array()) as $lid => $row) {
					$descriptions[(int)$lid] = array(
						'subject' => trim(html_entity_decode((string)($row['subject'] ?? ''), ENT_QUOTES, 'UTF-8')),
						'message' => trim(html_entity_decode((string)($row['message'] ?? ''), ENT_QUOTES, 'UTF-8'))
					);
				}

				$this->model()->saveTemplate($store_id, array(
					'template_id'        => (int)($post['template_id'] ?? 0),
					'name'               => $name,
					'order_status_id'    => (int)($post['order_status_id'] ?? 0),
					'delay_hours'        => max(0, (int)($post['delay_hours'] ?? 0)),
					'customer_group_ids' => array_values(array_unique(array_map('intval', (array)($post['customer_group_ids'] ?? array())))),
					'product_ids'        => array_values(array_unique(array_map('intval', (array)($post['product_ids'] ?? array())))),
					'discount_type'      => $discount_type,
					'discount'           => $discount,
					'min_total'          => max(0, (float)($post['min_total'] ?? 0)),
					'valid_days'         => max(1, min(365, (int)($post['valid_days'] ?? 7))),
					'status'             => (int)!empty($post['status']),
					'descriptions'       => $descriptions
				));

				$json['success'] = $this->language->get('text_template_saved');
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function deleteTemplate(): void {
		$this->load->language($this->route);

		$json = array();
		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		} else {
			$template_id = (int)($this->request->post['template_id'] ?? 0);
			if ($template_id > 0) {
				$this->model()->deleteTemplate($template_id);
			}
			$json['success'] = $this->language->get('text_template_deleted');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install(): void {
		$this->model()->ensureTables();
		$complete = (array)$this->config->get('config_complete_status');
		$this->model()->seedDefault((int)($complete[0] ?? 5));

		$this->load->model('setting/setting');
		$existing = $this->model_setting_setting->getSetting('module_orderfollowup', 0);
		if (empty($existing['module_orderfollowup_cron_key'])) {
			$this->model_setting_setting->editSetting('module_orderfollowup', array(
				'module_orderfollowup_status'   => 0,
				'module_orderfollowup_cron_key' => bin2hex(random_bytes(16))
			), 0);
		}
	}

	public function uninstall(): void {
	}
}

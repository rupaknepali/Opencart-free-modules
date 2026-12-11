<?php
/**
 * Admin Global Search for OpenCart 3: a search box in the admin header that finds orders, customers, products,
 * categories, coupons and information pages as you type. Each user only sees the groups their user group may open.
 */
class ControllerExtensionModuleAdminsearch extends Controller {
	private $error = array();

	/**
	 * Result group => model method, the admin page a user group needs access to, and the page each result opens.
	 */
	private function groups(): array {
		return array(
			'order'       => array('method' => 'getOrders', 'permission' => 'sale/order', 'link' => 'sale/order/info', 'key' => 'order_id', 'icon' => 'fa fa-shopping-cart'),
			'customer'    => array('method' => 'getCustomers', 'permission' => 'customer/customer', 'link' => 'customer/customer/edit', 'key' => 'customer_id', 'icon' => 'fa fa-user'),
			'product'     => array('method' => 'getProducts', 'permission' => 'catalog/product', 'link' => 'catalog/product/edit', 'key' => 'product_id', 'icon' => 'fa fa-tag'),
			'category'    => array('method' => 'getCategories', 'permission' => 'catalog/category', 'link' => 'catalog/category/edit', 'key' => 'category_id', 'icon' => 'fa fa-folder'),
			'coupon'      => array('method' => 'getCoupons', 'permission' => 'marketing/coupon', 'link' => 'marketing/coupon/edit', 'key' => 'coupon_id', 'icon' => 'fa fa-ticket'),
			'information' => array('method' => 'getInformations', 'permission' => 'catalog/information', 'link' => 'catalog/information/edit', 'key' => 'information_id', 'icon' => 'fa fa-file-text-o')
		);
	}

	private function defaults(): array {
		$defaults = array(
			'module_adminsearch_status' => 0,
			'module_adminsearch_limit'  => 5
		);

		foreach (array_keys($this->groups()) as $group) {
			$defaults['module_adminsearch_' . $group] = 1;
		}

		return $defaults;
	}

	/**
	 * Saved settings with defaults for keys that were never saved (Config::get() returns null for those).
	 */
	private function settings(): array {
		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('module_adminsearch');

		$settings = array();

		foreach ($this->defaults() as $key => $value) {
			$settings[$key] = array_key_exists($key, $setting) ? (int)$setting[$key] : $value;
		}

		return $settings;
	}

	public function index(): void {
		$this->load->language('extension/module/adminsearch');

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$post = array();

		if ($this->request->server['REQUEST_METHOD'] == 'POST') {
			$post = array(
				'module_adminsearch_status' => (int)!empty($this->request->post['module_adminsearch_status']),
				'module_adminsearch_limit'  => isset($this->request->post['module_adminsearch_limit']) ? (int)$this->request->post['module_adminsearch_limit'] : 0
			);

			foreach (array_keys($this->groups()) as $group) {
				$post['module_adminsearch_' . $group] = (int)!empty($this->request->post['module_adminsearch_' . $group]);
			}

			if (!$this->user->hasPermission('modify', 'extension/module/adminsearch')) {
				$this->error['warning'] = $this->language->get('error_permission');
			}

			if ($post['module_adminsearch_limit'] < 1 || $post['module_adminsearch_limit'] > 20) {
				$this->error['limit'] = $this->language->get('error_limit');
			}

			if (!$this->error) {
				$this->load->model('setting/setting');

				$this->model_setting_setting->editSetting('module_adminsearch', $post);

				$this->session->data['success'] = $this->language->get('text_success');

				$this->response->redirect($this->url->link('extension/module/adminsearch', $token, true));
			}
		}

		$data['breadcrumbs'] = array(
			array('text' => $this->language->get('text_home'), 'href' => $this->url->link('common/dashboard', $token, true)),
			array('text' => $this->language->get('text_extension'), 'href' => $this->url->link('marketplace/extension', $token . '&type=module', true)),
			array('text' => $this->language->get('heading_title'), 'href' => $this->url->link('extension/module/adminsearch', $token, true))
		);

		foreach (array('warning', 'limit') as $key) {
			$data['error_' . $key] = isset($this->error[$key]) ? $this->error[$key] : '';
		}

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];

			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['action'] = $this->url->link('extension/module/adminsearch', $token, true);
		$data['cancel'] = $this->url->link('marketplace/extension', $token . '&type=module', true);
		$data['text_access'] = sprintf($this->language->get('text_access'), $this->url->link('user/user_permission', $token, true));

		$data += $post ? $post : $this->settings();

		$data['groups'] = array();

		foreach ($this->groups() as $group => $info) {
			$data['groups'][] = array('code' => $group, 'name' => $this->language->get('text_' . $group), 'help' => $this->language->get('text_' . $group . '_help'), 'icon' => $info['icon'], 'value' => $data['module_adminsearch_' . $group]);
		}

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/adminsearch', $data));
	}

	/**
	 * Event admin/view/common/header/after: the search box, left of the user menu.
	 */
	public function html(&$route, &$args, &$output) {
		if (!$this->config->get('module_adminsearch_status') || !$this->user->isLogged() || empty($this->session->data['user_token']) || !$this->user->hasPermission('access', 'extension/module/adminsearch')) {
			return;
		}

		$position = strpos($output, '<ul class="nav navbar-nav navbar-right">');

		if ($position === false) {
			return;
		}

		// A sub key keeps these texts apart from the language variables of the page being shown.
		$this->load->language('extension/module/adminsearch', 'adminsearch');

		$language = $this->language->get('adminsearch');

		$data['search'] = html_entity_decode($this->url->link('extension/module/adminsearch/search', 'user_token=' . $this->session->data['user_token'], true), ENT_QUOTES, 'UTF-8');
		$data['placeholder'] = $language->get('text_placeholder');
		$data['text_no_results'] = $language->get('text_no_results');
		$data['text_searching'] = $language->get('text_searching');

		$output = substr_replace($output, $this->load->view('extension/module/adminsearch_box', $data), $position, 0);
	}

	/**
	 * The results as JSON: [{title, icon, items: [{name, info, href}]}].
	 */
	public function search(): void {
		$this->load->language('extension/module/adminsearch');

		$json = array('groups' => array());

		// Request data arrives HTML-encoded, the same way OpenCart stores names, so it is compared as it is.
		$text = isset($this->request->get['q']) ? trim((string)$this->request->get['q']) : '';

		$settings = $this->settings();

		if ($settings['module_adminsearch_status'] && (utf8_strlen($text) >= 2 || ctype_digit($text)) && utf8_strlen($text) <= 64) {
			$this->load->model('extension/module/adminsearch');

			$token = 'user_token=' . $this->session->data['user_token'];

			$limit = $settings['module_adminsearch_limit'];

			foreach ($this->groups() as $group => $info) {
				// A single digit only looks up an order ID.
				if (!$settings['module_adminsearch_' . $group] || !$this->user->hasPermission('access', $info['permission']) || (utf8_strlen($text) < 2 && $group != 'order')) {
					continue;
				}

				$items = array();

				foreach ($this->model_extension_module_adminsearch->{$info['method']}($text, $limit) as $row) {
					list($name, $extra) = $this->describe($group, $row);

					$items[] = array(
						'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
						'info' => html_entity_decode($extra, ENT_QUOTES, 'UTF-8'),
						'href' => html_entity_decode($this->url->link($info['link'], $token . '&' . $info['key'] . '=' . (int)$row[$info['key']], true), ENT_QUOTES, 'UTF-8')
					);
				}

				if ($items) {
					$json['groups'][] = array('title' => $this->language->get('text_' . $group), 'icon' => $info['icon'], 'items' => $items);
				}
			}
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * The name and the grey detail line of one result.
	 */
	private function describe(string $group, array $row): array {
		$disabled = isset($row['status']) && !$row['status'] ? ' · ' . $this->language->get('text_off') : '';

		switch ($group) {
			case 'order':
				return array('#' . $row['order_id'] . ' ' . $row['firstname'] . ' ' . $row['lastname'], $this->currency->format((float)$row['total'], $row['currency_code'], (float)$row['currency_value']) . ' · ' . $row['status'] . ' · ' . date($this->language->get('date_format_short'), strtotime($row['date_added'])));
			case 'customer':
				return array($row['firstname'] . ' ' . $row['lastname'], $row['email'] . $disabled);
			case 'product':
				return array($row['name'], sprintf($this->language->get('text_product_info'), $row['model'], $row['quantity']) . $disabled);
			case 'coupon':
				return array($row['name'], $row['code'] . $disabled);
			case 'information':
				return array($row['title'], ltrim($disabled, ' ·'));
			default:
				return array($row['name'], ltrim($disabled, ' ·'));
		}
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('adminsearch_header');
		$this->model_setting_event->addEvent('adminsearch_header', 'admin/view/common/header/after', 'extension/module/adminsearch/html', 1, 0);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('adminsearch_header');
	}
}

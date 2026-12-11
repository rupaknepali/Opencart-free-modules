<?php
namespace Opencart\Admin\Controller\Extension\Adminsearch\Module;
/**
 * Admin Global Search: a search box in the admin header that finds orders, customers, products, categories,
 * coupons and information pages as you type. Each user only sees the groups their user group may open.
 */
class Adminsearch extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/adminsearch/module/adminsearch';

	/**
	 * Result group => the admin page a user group needs access to, and the page each result opens.
	 */
	private function groups(): array {
		return [
			'order'       => ['method' => 'getOrders', 'permission' => 'sale/order', 'link' => 'sale/order.info', 'key' => 'order_id', 'icon' => 'fa-solid fa-cart-shopping'],
			'customer'    => ['method' => 'getCustomers', 'permission' => 'customer/customer', 'link' => 'customer/customer.form', 'key' => 'customer_id', 'icon' => 'fa-solid fa-user'],
			'product'     => ['method' => 'getProducts', 'permission' => 'catalog/product', 'link' => 'catalog/product.form', 'key' => 'product_id', 'icon' => 'fa-solid fa-tag'],
			'category'    => ['method' => 'getCategories', 'permission' => 'catalog/category', 'link' => 'catalog/category.form', 'key' => 'category_id', 'icon' => 'fa-solid fa-folder'],
			'coupon'      => ['method' => 'getCoupons', 'permission' => 'marketing/coupon', 'link' => 'marketing/coupon.form', 'key' => 'coupon_id', 'icon' => 'fa-solid fa-ticket'],
			'information' => ['method' => 'getInformations', 'permission' => 'catalog/information', 'link' => 'catalog/information.form', 'key' => 'information_id', 'icon' => 'fa-solid fa-file-lines']
		];
	}

	private function defaults(): array {
		$defaults = [
			'module_adminsearch_status' => 0,
			'module_adminsearch_limit'  => 5
		];

		foreach (array_keys($this->groups()) as $group) {
			$defaults['module_adminsearch_' . $group] = 1;
		}

		return $defaults;
	}

	/**
	 * Saved settings with defaults for keys that were never saved (Config::get() returns '' for those).
	 */
	private function settings(): array {
		$this->load->model('setting/setting');

		$setting = $this->model_setting_setting->getSetting('module_adminsearch');

		$settings = [];

		foreach ($this->defaults() as $key => $value) {
			$settings[$key] = array_key_exists($key, $setting) ? (int)$setting[$key] : $value;
		}

		return $settings;
	}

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
		$data['user_group'] = $this->url->link('user/user_permission', $token);

		$data += $this->settings();

		$data['groups'] = [];

		foreach ($this->groups() as $group => $info) {
			$data['groups'][] = ['code' => $group, 'name' => $this->language->get('text_' . $group), 'help' => $this->language->get('text_' . $group . '_help'), 'icon' => $info['icon'], 'value' => $data['module_adminsearch_' . $group]];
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
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$limit = (int)($this->request->post['module_adminsearch_limit'] ?? 0);

		if ($limit < 1 || $limit > 20) {
			$json['error']['limit'] = $this->language->get('error_limit');
		}

		if (!$json) {
			$setting = [
				'module_adminsearch_status' => (int)!empty($this->request->post['module_adminsearch_status']),
				'module_adminsearch_limit'  => $limit
			];

			foreach (array_keys($this->groups()) as $group) {
				$setting['module_adminsearch_' . $group] = (int)!empty($this->request->post['module_adminsearch_' . $group]);
			}

			$this->load->model('setting/setting');

			$this->model_setting_setting->editSetting('module_adminsearch', $setting);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Event admin/view/common/header/after: the search box, left of the notification bell.
	 */
	public function html(string &$route, array &$args, mixed &$output): void {
		if (!$this->config->get('module_adminsearch_status') || !$this->user->isLogged() || empty($this->session->data['user_token']) || !$this->user->hasPermission('access', $this->route)) {
			return;
		}

		$position = strpos($output, '<ul class="nav navbar-nav">');

		if ($position === false) {
			return;
		}

		// A prefix keeps these texts apart from the language variables of the page being shown.
		$this->load->language($this->route, 'adminsearch');

		$data['search'] = html_entity_decode($this->url->link($this->route . '.search', 'user_token=' . $this->session->data['user_token']), ENT_QUOTES, 'UTF-8');
		$data['placeholder'] = $this->language->get('adminsearch_text_placeholder');
		$data['text_no_results'] = $this->language->get('adminsearch_text_no_results');
		$data['text_searching'] = $this->language->get('adminsearch_text_searching');

		$output = substr_replace($output, $this->load->view('extension/adminsearch/module/adminsearch_box', $data), $position, 0);
	}

	/**
	 * The results as JSON: [{title, icon, items: [{name, info, href}]}].
	 */
	public function search(): void {
		$this->load->language($this->route);

		$json = ['groups' => []];

		// Request data arrives HTML-encoded, the same way OpenCart stores names, so it is compared as it is.
		$text = trim((string)($this->request->get['q'] ?? ''));

		$settings = $this->settings();

		if ($settings['module_adminsearch_status'] && (oc_strlen($text) >= 2 || ctype_digit($text)) && oc_strlen($text) <= 64) {
			$this->load->model($this->route);

			$model = $this->model_extension_adminsearch_module_adminsearch;

			$token = 'user_token=' . $this->session->data['user_token'];

			$limit = $settings['module_adminsearch_limit'];

			foreach ($this->groups() as $group => $info) {
				// A single digit only looks up an order ID.
				if (!$settings['module_adminsearch_' . $group] || !$this->user->hasPermission('access', $info['permission']) || (oc_strlen($text) < 2 && $group != 'order')) {
					continue;
				}

				$items = [];

				foreach ($model->{$info['method']}($text, $limit) as $row) {
					[$name, $extra] = $this->describe($group, $row);

					$items[] = [
						'name' => html_entity_decode($name, ENT_QUOTES, 'UTF-8'),
						'info' => html_entity_decode($extra, ENT_QUOTES, 'UTF-8'),
						'href' => html_entity_decode($this->url->link($info['link'], $token . '&' . $info['key'] . '=' . (int)$row[$info['key']]), ENT_QUOTES, 'UTF-8')
					];
				}

				if ($items) {
					$json['groups'][] = ['title' => $this->language->get('text_' . $group), 'icon' => $info['icon'], 'items' => $items];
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
		$disabled = isset($row['status']) && !$row['status'] ? ' · ' . $this->language->get('text_disabled') : '';

		switch ($group) {
			case 'order':
				return ['#' . $row['order_id'] . ' ' . $row['firstname'] . ' ' . $row['lastname'], $this->currency->format((float)$row['total'], $row['currency_code'], (float)$row['currency_value']) . ' · ' . $row['status'] . ' · ' . date($this->language->get('date_format_short'), strtotime($row['date_added']))];
			case 'customer':
				return [$row['firstname'] . ' ' . $row['lastname'], $row['email'] . $disabled];
			case 'product':
				return [$row['name'], sprintf($this->language->get('text_product_info'), $row['model'], $row['quantity']) . $disabled];
			case 'coupon':
				return [$row['name'], $row['code'] . $disabled];
			case 'information':
				return [$row['title'], ltrim($disabled, ' ·')];
			default:
				return [$row['name'], ltrim($disabled, ' ·')];
		}
	}

	public function install(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('adminsearch_header');
		$this->model_setting_event->addEvent(['code' => 'adminsearch_header', 'description' => 'Admin Global Search', 'trigger' => 'admin/view/common/header/after', 'action' => $this->route . '.html', 'status' => 1, 'sort_order' => 0]);
	}

	public function uninstall(): void {
		$this->load->model('setting/event');

		$this->model_setting_event->deleteEventByCode('adminsearch_header');
	}
}

<?php
/**
 * Admin controller for Webocreation MCP Server (OpenCart 3.0.5.1).
 */
class ControllerExtensionModuleMcpserver extends Controller {
	private $error = array();

	private function getDefaults() {
		return array(
			'status'                 => 0,
			'bearer_token'           => '',
			'rate_limit'             => 60,
			'tool_search_products'   => 1,
			'tool_get_product'       => 1,
			'tool_check_stock'       => 1,
			'tool_get_order_status'  => 0,
			'tool_create_cart_link'  => 1,
			'max_results'            => 20
		);
	}

	public function index() {
		$this->load->language('extension/module/mcpserver');

		$this->document->setTitle($this->language->get('heading_title'));

		$this->load->model('setting/setting');

		if (($this->request->server['REQUEST_METHOD'] == 'POST') && $this->validate()) {
			$post = $this->request->post;

			$settings = array(
				'module_mcpserver_status'                => !empty($post['module_mcpserver_status']) ? 1 : 0,
				'module_mcpserver_bearer_token'          => trim((string)$post['module_mcpserver_bearer_token']),
				'module_mcpserver_rate_limit'            => (int)$post['module_mcpserver_rate_limit'],
				'module_mcpserver_tool_search_products'  => !empty($post['module_mcpserver_tool_search_products']) ? 1 : 0,
				'module_mcpserver_tool_get_product'      => !empty($post['module_mcpserver_tool_get_product']) ? 1 : 0,
				'module_mcpserver_tool_check_stock'      => !empty($post['module_mcpserver_tool_check_stock']) ? 1 : 0,
				'module_mcpserver_tool_get_order_status' => !empty($post['module_mcpserver_tool_get_order_status']) ? 1 : 0,
				'module_mcpserver_tool_create_cart_link' => !empty($post['module_mcpserver_tool_create_cart_link']) ? 1 : 0,
				'module_mcpserver_max_results'           => (int)$post['module_mcpserver_max_results']
			);

			$this->model_setting_setting->editSetting('module_mcpserver', $settings);

			$this->session->data['success'] = $this->language->get('text_success');

			$this->response->redirect($this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true));
		}

		$data['error_warning'] = isset($this->error['warning']) ? $this->error['warning'] : '';
		$data['error_bearer_token'] = isset($this->error['bearer_token']) ? $this->error['bearer_token'] : '';
		$data['error_rate_limit'] = isset($this->error['rate_limit']) ? $this->error['rate_limit'] : '';
		$data['error_max_results'] = isset($this->error['max_results']) ? $this->error['max_results'] : '';

		if (isset($this->session->data['success'])) {
			$data['success'] = $this->session->data['success'];
			unset($this->session->data['success']);
		} else {
			$data['success'] = '';
		}

		$data['breadcrumbs'] = array();

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_home'),
			'href' => $this->url->link('common/dashboard', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('text_extension'),
			'href' => $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true)
		);

		$data['breadcrumbs'][] = array(
			'text' => $this->language->get('heading_title'),
			'href' => $this->url->link('extension/module/mcpserver', 'user_token=' . $this->session->data['user_token'], true)
		);

		$data['action'] = $this->url->link('extension/module/mcpserver', 'user_token=' . $this->session->data['user_token'], true);
		$data['cancel'] = $this->url->link('marketplace/extension', 'user_token=' . $this->session->data['user_token'] . '&type=module', true);
		$data['rotate_token_url'] = str_replace('&amp;', '&', $this->url->link('extension/module/mcpserver/rotateToken', 'user_token=' . $this->session->data['user_token'], true));
		$data['clear_logs_url'] = str_replace('&amp;', '&', $this->url->link('extension/module/mcpserver/clearLogs', 'user_token=' . $this->session->data['user_token'], true));
		$data['user_token'] = $this->session->data['user_token'];

		$saved = $this->model_setting_setting->getSetting('module_mcpserver');

		foreach ($this->getDefaults() as $key => $value) {
			$full_key = 'module_mcpserver_' . $key;
			if (isset($this->request->post[$full_key])) {
				$data[$full_key] = $this->request->post[$full_key];
			} elseif (array_key_exists($full_key, $saved)) {
				$data[$full_key] = $saved[$full_key];
			} else {
				$data[$full_key] = $value;
			}
		}

		if ($data['module_mcpserver_bearer_token'] === '') {
			$data['module_mcpserver_bearer_token'] = bin2hex(random_bytes(24));
		}

		$store_url = defined('HTTPS_CATALOG') ? HTTPS_CATALOG : (defined('HTTP_CATALOG') ? HTTP_CATALOG : '');
		$endpoint_url = rtrim($store_url, '/') . '/index.php?route=extension/api/mcpserver';
		$data['endpoint_url'] = $endpoint_url;

		$claude_config = array(
			'mcpServers' => array(
				'opencart-store' => array(
					'command' => 'npx',
					'args'    => array(
						'-y',
						'mcp-remote',
						$endpoint_url,
						'--header',
						'Authorization: Bearer ' . $data['module_mcpserver_bearer_token']
					)
				)
			)
		);
		$data['claude_config_json'] = json_encode($claude_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

		$this->load->model('extension/module/mcpserver');

		$data['logs'] = $this->model_extension_module_mcpserver->getLogs(50);
		$data['log_total'] = $this->model_extension_module_mcpserver->getTotalLogs();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view('extension/module/mcpserver', $data));
	}

	public function rotateToken() {
		$this->load->language('extension/module/mcpserver');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/mcpserver')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$new_token = bin2hex(random_bytes(24));

			$this->load->model('setting/setting');

			$saved = $this->model_setting_setting->getSetting('module_mcpserver');
			$settings = array();

			foreach ($this->getDefaults() as $key => $value) {
				$full_key = 'module_mcpserver_' . $key;
				$settings[$full_key] = array_key_exists($full_key, $saved) ? $saved[$full_key] : $value;
			}

			$settings['module_mcpserver_bearer_token'] = $new_token;

			$this->model_setting_setting->editSetting('module_mcpserver', $settings);

			$json['token'] = $new_token;
			$json['success'] = $this->language->get('text_success_token');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function clearLogs() {
		$this->load->language('extension/module/mcpserver');

		$json = array();

		if (!$this->user->hasPermission('modify', 'extension/module/mcpserver')) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('extension/module/mcpserver');
			$this->model_extension_module_mcpserver->clearLogs();

			$json['success'] = $this->language->get('text_success_logs');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	public function install() {
		$this->load->model('extension/module/mcpserver');
		$this->model_extension_module_mcpserver->install();

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_mcpserver');
		$settings = array();

		foreach ($this->getDefaults() as $key => $value) {
			$full_key = 'module_mcpserver_' . $key;
			$settings[$full_key] = array_key_exists($full_key, $saved) ? $saved[$full_key] : $value;
		}

		if (empty($settings['module_mcpserver_bearer_token'])) {
			$settings['module_mcpserver_bearer_token'] = bin2hex(random_bytes(24));
		}

		$this->model_setting_setting->editSetting('module_mcpserver', $settings);
	}

	public function uninstall() {
		$this->load->model('extension/module/mcpserver');
		$this->model_extension_module_mcpserver->uninstall();
	}

	protected function validate() {
		if (!$this->user->hasPermission('modify', 'extension/module/mcpserver')) {
			$this->error['warning'] = $this->language->get('error_permission');
		}

		$rate_limit = isset($this->request->post['module_mcpserver_rate_limit']) ? (int)$this->request->post['module_mcpserver_rate_limit'] : 0;
		if ($rate_limit < 1 || $rate_limit > 10000) {
			$this->error['rate_limit'] = $this->language->get('error_rate_limit');
		}

		$max_results = isset($this->request->post['module_mcpserver_max_results']) ? (int)$this->request->post['module_mcpserver_max_results'] : 0;
		if ($max_results < 1 || $max_results > 100) {
			$this->error['max_results'] = $this->language->get('error_max_results');
		}

		$bearer_token = isset($this->request->post['module_mcpserver_bearer_token']) ? trim((string)$this->request->post['module_mcpserver_bearer_token']) : '';
		if (strlen($bearer_token) < 16) {
			$this->error['bearer_token'] = $this->language->get('error_bearer_token');
		}

		if ($this->error && !isset($this->error['warning'])) {
			$this->error['warning'] = $this->language->get('error_warning');
		}

		return !$this->error;
	}
}

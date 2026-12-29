<?php
namespace Opencart\Admin\Controller\Extension\Mcpserver\Module;

/**
 * Admin controller for Webocreation MCP Server (Agentic Commerce Endpoint).
 */
class Mcpserver extends \Opencart\System\Engine\Controller {
	private string $route = 'extension/mcpserver/module/mcpserver';

	/**
	 * Default module settings (excluding dynamic bearer_token).
	 */
	private function getDefaults(): array {
		return [
			'status'                 => 0,
			'bearer_token'           => '',
			'rate_limit'             => 60,
			'tool_search_products'   => 1,
			'tool_get_product'       => 1,
			'tool_check_stock'       => 1,
			'tool_get_order_status'  => 0,
			'tool_create_cart_link'  => 1,
			'max_results'            => 20
		];
	}

	/**
	 * Render the MCP Server admin configuration page.
	 */
	public function index(): void {
		$this->load->language($this->route);

		$this->document->setTitle($this->language->get('heading_title'));

		$token = 'user_token=' . $this->session->data['user_token'];

		$data['breadcrumbs'] = [
			[
				'text' => $this->language->get('text_home'),
				'href' => $this->url->link('common/dashboard', $token)
			],
			[
				'text' => $this->language->get('text_extension'),
				'href' => $this->url->link('marketplace/extension', $token . '&type=module')
			],
			[
				'text' => $this->language->get('heading_title'),
				'href' => $this->url->link($this->route, $token)
			]
		];

		$data['save'] = $this->url->link($this->route . '.save', $token);
		$data['back'] = $this->url->link('marketplace/extension', $token . '&type=module');
		$data['rotate_token_url'] = $this->url->link($this->route . '.rotateToken', $token);
		$data['clear_logs_url'] = $this->url->link($this->route . '.clearLogs', $token);
		$data['user_token'] = $this->session->data['user_token'];

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_mcpserver');

		foreach ($this->getDefaults() as $key => $value) {
			$data['module_mcpserver_' . $key] = array_key_exists('module_mcpserver_' . $key, $saved) ? $saved['module_mcpserver_' . $key] : $value;
		}

		// Ensure a token exists if admin opens settings before re-installing
		if ($data['module_mcpserver_bearer_token'] === '') {
			$data['module_mcpserver_bearer_token'] = bin2hex(random_bytes(24));
		}

		$store_url = defined('HTTP_CATALOG') ? HTTP_CATALOG : '';
		$endpoint_url = rtrim($store_url, '/') . '/index.php?route=extension/mcpserver/api/mcp';
		$data['endpoint_url'] = $endpoint_url;

		$claude_config = [
			'mcpServers' => [
				'opencart-store' => [
					'command' => 'npx',
					'args'    => [
						'-y',
						'mcp-remote',
						$endpoint_url,
						'--header',
						'Authorization: Bearer ' . $data['module_mcpserver_bearer_token']
					]
				]
			]
		];
		$data['claude_config_json'] = json_encode($claude_config, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES);

		$this->load->model('extension/mcpserver/module/mcpserver');

		$data['logs'] = $this->model_extension_mcpserver_module_mcpserver->getLogs(50);
		$data['log_total'] = $this->model_extension_mcpserver_module_mcpserver->getTotalLogs();

		$data['header'] = $this->load->controller('common/header');
		$data['column_left'] = $this->load->controller('common/column_left');
		$data['footer'] = $this->load->controller('common/footer');

		$this->response->setOutput($this->load->view($this->route, $data));
	}

	/**
	 * Save module settings via AJAX.
	 */
	public function save(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error']['warning'] = $this->language->get('error_permission');
		}

		$post = $this->request->post;

		$rate_limit = (int)($post['module_mcpserver_rate_limit'] ?? 0);
		if ($rate_limit < 1 || $rate_limit > 10000) {
			$json['error']['rate_limit'] = $this->language->get('error_rate_limit');
		}

		$max_results = (int)($post['module_mcpserver_max_results'] ?? 0);
		if ($max_results < 1 || $max_results > 100) {
			$json['error']['max_results'] = $this->language->get('error_max_results');
		}

		$bearer_token = trim((string)($post['module_mcpserver_bearer_token'] ?? ''));
		if (strlen($bearer_token) < 16) {
			$json['error']['bearer_token'] = $this->language->get('error_bearer_token');
		}

		if (isset($json['error']) && !isset($json['error']['warning'])) {
			$json['error']['warning'] = $this->language->get('error_warning');
		}

		if (!$json) {
			$this->load->model('setting/setting');

			$settings = [
				'module_mcpserver_status'                => !empty($post['module_mcpserver_status']) ? 1 : 0,
				'module_mcpserver_bearer_token'          => $bearer_token,
				'module_mcpserver_rate_limit'            => $rate_limit,
				'module_mcpserver_tool_search_products'  => !empty($post['module_mcpserver_tool_search_products']) ? 1 : 0,
				'module_mcpserver_tool_get_product'      => !empty($post['module_mcpserver_tool_get_product']) ? 1 : 0,
				'module_mcpserver_tool_check_stock'      => !empty($post['module_mcpserver_tool_check_stock']) ? 1 : 0,
				'module_mcpserver_tool_get_order_status' => !empty($post['module_mcpserver_tool_get_order_status']) ? 1 : 0,
				'module_mcpserver_tool_create_cart_link' => !empty($post['module_mcpserver_tool_create_cart_link']) ? 1 : 0,
				'module_mcpserver_max_results'           => $max_results
			];

			$this->model_setting_setting->editSetting('module_mcpserver', $settings);

			$json['success'] = $this->language->get('text_success');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Generate and persist a new 48-char hex Bearer token via AJAX.
	 */
	public function rotateToken(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$new_token = bin2hex(random_bytes(24));

			$this->load->model('setting/setting');

			$saved = $this->model_setting_setting->getSetting('module_mcpserver');
			$settings = [];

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

	/**
	 * Clear all audit log records via AJAX.
	 */
	public function clearLogs(): void {
		$this->load->language($this->route);

		$json = [];

		if (!$this->user->hasPermission('modify', $this->route)) {
			$json['error'] = $this->language->get('error_permission');
		}

		if (!$json) {
			$this->load->model('extension/mcpserver/module/mcpserver');
			$this->model_extension_mcpserver_module_mcpserver->clearLogs();

			$json['success'] = $this->language->get('text_success_logs');
		}

		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode($json));
	}

	/**
	 * Install database tables and seed default settings with a generated 48-char hex token.
	 */
	public function install(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		$this->load->model('extension/mcpserver/module/mcpserver');
		$this->model_extension_mcpserver_module_mcpserver->install();

		$this->load->model('setting/setting');

		$saved = $this->model_setting_setting->getSetting('module_mcpserver');
		$settings = [];

		foreach ($this->getDefaults() as $key => $value) {
			$full_key = 'module_mcpserver_' . $key;
			$settings[$full_key] = array_key_exists($full_key, $saved) ? $saved[$full_key] : $value;
		}

		if (empty($settings['module_mcpserver_bearer_token'])) {
			$settings['module_mcpserver_bearer_token'] = bin2hex(random_bytes(24));
		}

		$this->model_setting_setting->editSetting('module_mcpserver', $settings);
	}

	/**
	 * Remove database tables on module uninstall.
	 */
	public function uninstall(): void {
		if (!$this->user->hasPermission('modify', 'extension/module')) {
			return;
		}

		$this->load->model('extension/mcpserver/module/mcpserver');
		$this->model_extension_mcpserver_module_mcpserver->uninstall();
	}
}

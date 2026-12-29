<?php
namespace Opencart\Catalog\Controller\Extension\Mcpserver\Api;

/**
 * Catalog JSON-RPC 2.0 MCP Server endpoint for Agentic Commerce.
 * Route: index.php?route=extension/mcpserver/api/mcp
 */
class Mcp extends \Opencart\System\Engine\Controller {
	private const PROTOCOL_VERSION = '2024-11-05';
	private const SERVER_NAME = 'webocreation-opencart-mcp';
	private const SERVER_VERSION = '1.0.0';

	/**
	 * Handle incoming MCP JSON-RPC 2.0 POST requests.
	 */
	public function index(): void {
		$this->load->model('extension/mcpserver/api/mcp');
		$ip = $this->getClientIp();

		if (strtoupper($this->request->server['REQUEST_METHOD'] ?? '') !== 'POST') {
			$this->sendJsonRpcError(null, -32600, 'Method Not Allowed. Use HTTP POST with JSON-RPC 2.0.', 405);
			return;
		}

		if (!(int)$this->config->get('module_mcpserver_status')) {
			$this->model_extension_mcpserver_api_mcp->logRequest('system', $ip, 503, 'Module disabled');
			$this->sendJsonRpcError(null, -32000, 'MCP Server is currently disabled.', 503);
			return;
		}

		// Bearer token authentication
		$expected_token = (string)$this->config->get('module_mcpserver_bearer_token');
		$provided_token = $this->extractBearerToken();

		if ($expected_token === '' || $provided_token === '' || !hash_equals($expected_token, $provided_token)) {
			$this->model_extension_mcpserver_api_mcp->logRequest('auth', $ip, 401, 'Invalid or missing Bearer token');
			$this->sendJsonRpcError(null, -32001, 'Unauthorized: invalid or missing Bearer token.', 401);
			return;
		}

		// Per-minute rate limiting
		$rate_limit = max(1, (int)$this->config->get('module_mcpserver_rate_limit'));
		if (!$this->model_extension_mcpserver_api_mcp->checkRateLimit($ip, $rate_limit)) {
			$this->model_extension_mcpserver_api_mcp->logRequest('rate_limit', $ip, 429, 'Rate limit exceeded (' . $rate_limit . '/min)');
			$this->sendJsonRpcError(null, -32002, 'Too Many Requests: rate limit exceeded.', 429);
			return;
		}

		$raw = file_get_contents('php://input');
		$payload = json_decode((string)$raw, true);

		if (!is_array($payload) || ($payload['jsonrpc'] ?? '') !== '2.0' || empty($payload['method']) || !is_string($payload['method'])) {
			$this->model_extension_mcpserver_api_mcp->logRequest('parse', $ip, 400, 'Invalid JSON-RPC 2.0 payload');
			$this->sendJsonRpcError($payload['id'] ?? null, -32600, 'Invalid JSON-RPC 2.0 request.', 400);
			return;
		}

		$id = $payload['id'] ?? null;
		$method = $payload['method'];
		$params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : [];

		switch ($method) {
			case 'initialize':
				$this->model_extension_mcpserver_api_mcp->logRequest('initialize', $ip, 200, 'Client initialized');
				$this->sendJsonRpcResult($id, [
					'protocolVersion' => self::PROTOCOL_VERSION,
					'capabilities'    => [
						'tools' => [
							'listChanged' => false
						]
					],
					'serverInfo'      => [
						'name'    => self::SERVER_NAME,
						'version' => self::SERVER_VERSION
					]
				]);
				return;

			case 'notifications/initialized':
				$this->model_extension_mcpserver_api_mcp->logRequest('notifications/initialized', $ip, 202, 'Initialized notification');
				http_response_code(202);
				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput('');
				return;

			case 'tools/list':
				$tools = $this->getEnabledToolDefinitions();
				$this->model_extension_mcpserver_api_mcp->logRequest('tools/list', $ip, 200, count($tools) . ' tools listed');
				$this->sendJsonRpcResult($id, ['tools' => $tools]);
				return;

			case 'tools/call':
				$tool_name = (string)($params['name'] ?? '');
				$arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : [];

				if ($tool_name === '') {
					$this->model_extension_mcpserver_api_mcp->logRequest('tools/call', $ip, 400, 'Missing tool name');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: tool name is required.', 400);
					return;
				}

				$this->handleToolCall($id, $tool_name, $arguments, $ip);
				return;

			default:
				$this->model_extension_mcpserver_api_mcp->logRequest($method, $ip, 404, 'Unknown method');
				$this->sendJsonRpcError($id, -32601, 'Method not found: ' . $method, 404);
				return;
		}
	}

	/**
	 * Dispatch a tools/call request after checking enabled tool scope.
	 */
	private function handleToolCall(mixed $id, string $tool_name, array $args, string $ip): void {
		$scope_map = [
			'search_products'  => 'module_mcpserver_tool_search_products',
			'get_product'      => 'module_mcpserver_tool_get_product',
			'check_stock'      => 'module_mcpserver_tool_check_stock',
			'get_order_status' => 'module_mcpserver_tool_get_order_status',
			'create_cart_link' => 'module_mcpserver_tool_create_cart_link'
		];

		if (!isset($scope_map[$tool_name])) {
			$this->model_extension_mcpserver_api_mcp->logRequest($tool_name, $ip, 404, 'Unknown tool');
			$this->sendJsonRpcError($id, -32601, 'Unknown tool: ' . $tool_name, 404);
			return;
		}

		if (!(int)$this->config->get($scope_map[$tool_name])) {
			$this->model_extension_mcpserver_api_mcp->logRequest($tool_name, $ip, 403, 'Tool disabled in settings');
			$this->sendJsonRpcError($id, -32003, 'Tool "' . $tool_name . '" is disabled by store policy.', 403);
			return;
		}

		$currency = (string)$this->config->get('config_currency');

		switch ($tool_name) {
			case 'search_products':
				$query_text = trim((string)($args['query'] ?? ''));
				$max_allowed = max(1, min(100, (int)$this->config->get('module_mcpserver_max_results') ?: 20));
				$limit = isset($args['limit']) ? min($max_allowed, max(1, (int)$args['limit'])) : $max_allowed;

				$rows = $this->model_extension_mcpserver_api_mcp->searchProducts($query_text, $limit);
				$results = [];

				foreach ($rows as $row) {
					$results[] = [
						'product_id'      => (int)$row['product_id'],
						'sku'             => (string)$row['sku'],
						'model'           => (string)$row['model'],
						'name'            => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
						'price'           => (float)$row['price'],
						'formatted_price' => $this->currency->format((float)$row['price'], $currency),
						'quantity'        => (int)$row['quantity'],
						'stock_status'    => (string)($row['stock_status'] ?? ''),
						'url'             => $this->url->link('product/product', 'product_id=' . (int)$row['product_id'])
					];
				}

				$this->model_extension_mcpserver_api_mcp->logRequest('search_products', $ip, 200, 'query="' . $query_text . '" count=' . count($results));
				$this->sendToolResult($id, ['products' => $results, 'total' => count($results)]);
				return;

			case 'get_product':
				$product_id = (int)($args['product_id'] ?? 0);
				$sku = trim((string)($args['sku'] ?? ''));

				if ($product_id <= 0 && $sku === '') {
					$this->model_extension_mcpserver_api_mcp->logRequest('get_product', $ip, 400, 'Missing product_id or sku');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: provide product_id or sku.', 400);
					return;
				}

				$product = $this->model_extension_mcpserver_api_mcp->getProduct($product_id, $sku);
				if (!$product) {
					$this->model_extension_mcpserver_api_mcp->logRequest('get_product', $ip, 404, 'Not found');
					$this->sendToolResult($id, ['error' => 'Product not found.'], true);
					return;
				}

				$data = [
					'product_id'      => (int)$product['product_id'],
					'sku'             => (string)$product['sku'],
					'model'           => (string)$product['model'],
					'name'            => html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8'),
					'description'     => trim(strip_tags(html_entity_decode((string)$product['description'], ENT_QUOTES, 'UTF-8'))),
					'manufacturer'    => (string)($product['manufacturer'] ?? ''),
					'price'           => (float)$product['price'],
					'formatted_price' => $this->currency->format((float)$product['price'], $currency),
					'quantity'        => (int)$product['quantity'],
					'stock_status'    => (string)($product['stock_status'] ?? ''),
					'url'             => $this->url->link('product/product', 'product_id=' . (int)$product['product_id']),
					'options'         => $product['options'],
					'attributes'      => $product['attributes']
				];

				$this->model_extension_mcpserver_api_mcp->logRequest('get_product', $ip, 200, 'product_id=' . (int)$product['product_id']);
				$this->sendToolResult($id, $data);
				return;

			case 'check_stock':
				$product_ids = isset($args['product_ids']) && is_array($args['product_ids']) ? $args['product_ids'] : [];
				if (!$product_ids) {
					$this->model_extension_mcpserver_api_mcp->logRequest('check_stock', $ip, 400, 'Missing product_ids');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: product_ids array is required.', 400);
					return;
				}

				$rows = $this->model_extension_mcpserver_api_mcp->checkStock($product_ids);
				$stock = [];
				foreach ($rows as $row) {
					$qty = (int)$row['quantity'];
					$active = (bool)$row['status'];
					$stock[] = [
						'product_id'   => (int)$row['product_id'],
						'sku'          => (string)$row['sku'],
						'name'         => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
						'quantity'     => $qty,
						'in_stock'     => $active && $qty > 0,
						'stock_status' => (string)($row['stock_status'] ?? '')
					];
				}

				$this->model_extension_mcpserver_api_mcp->logRequest('check_stock', $ip, 200, 'checked=' . count($stock));
				$this->sendToolResult($id, ['stock' => $stock]);
				return;

			case 'get_order_status':
				$order_id = (int)($args['order_id'] ?? 0);
				$email = trim((string)($args['email'] ?? ''));

				if ($order_id <= 0 || $email === '') {
					$this->model_extension_mcpserver_api_mcp->logRequest('get_order_status', $ip, 400, 'Missing order_id or email');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: both order_id and email are required.', 400);
					return;
				}

				$order = $this->model_extension_mcpserver_api_mcp->getOrderStatus($order_id, $email);
				if (!$order) {
					$this->model_extension_mcpserver_api_mcp->logRequest('get_order_status', $ip, 404, 'order_id=' . $order_id . ' mismatch/not found');
					$this->sendToolResult($id, ['error' => 'Order not found or email does not match.'], true);
					return;
				}

				$this->model_extension_mcpserver_api_mcp->logRequest('get_order_status', $ip, 200, 'order_id=' . $order_id);
				$this->sendToolResult($id, $order);
				return;

			case 'create_cart_link':
				$items = isset($args['items']) && is_array($args['items']) ? $args['items'] : [];
				if (!$items) {
					$this->model_extension_mcpserver_api_mcp->logRequest('create_cart_link', $ip, 400, 'Missing items');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: items array is required.', 400);
					return;
				}

				$requested_ids = [];
				foreach ($items as $item) {
					if (!empty($item['product_id'])) {
						$requested_ids[] = (int)$item['product_id'];
					}
				}

				$products = $this->model_extension_mcpserver_api_mcp->getProductsByIds($requested_ids);
				$summary_items = [];
				$subtotal = 0.0;

				foreach ($items as $item) {
					$pid = (int)($item['product_id'] ?? 0);
					$qty = max(1, (int)($item['quantity'] ?? 1));

					if (!isset($products[$pid])) {
						continue;
					}

					$p = $products[$pid];
					$unit_price = (float)$p['price'];
					$line_total = $unit_price * $qty;
					$subtotal += $line_total;

					$summary_items[] = [
						'product_id'           => $pid,
						'sku'                  => (string)$p['sku'],
						'name'                 => html_entity_decode((string)$p['name'], ENT_QUOTES, 'UTF-8'),
						'quantity'             => $qty,
						'available_quantity'   => (int)$p['quantity'],
						'unit_price'           => $unit_price,
						'formatted_unit_price' => $this->currency->format($unit_price, $currency),
						'line_total'           => $line_total,
						'formatted_line_total' => $this->currency->format($line_total, $currency),
						'product_url'          => $this->url->link('product/product', 'product_id=' . $pid)
					];
				}

				if (!$summary_items) {
					$this->model_extension_mcpserver_api_mcp->logRequest('create_cart_link', $ip, 404, 'No valid products found');
					$this->sendToolResult($id, ['error' => 'No valid active products found for the requested items.'], true);
					return;
				}

				$this->model_extension_mcpserver_api_mcp->logRequest('create_cart_link', $ip, 200, 'items=' . count($summary_items));
				$this->sendToolResult($id, [
					'items'           => $summary_items,
					'subtotal'        => $subtotal,
					'formatted_total' => $this->currency->format($subtotal, $currency),
					'currency'        => $currency,
					'cart_url'        => $this->url->link('checkout/cart'),
					'checkout_url'    => $this->url->link('checkout/checkout')
				]);
				return;
		}
	}

	/**
	 * Build MCP tool schemas for currently enabled tools.
	 */
	private function getEnabledToolDefinitions(): array {
		$tools = [];

		if ((int)$this->config->get('module_mcpserver_tool_search_products')) {
			$tools[] = [
				'name'        => 'search_products',
				'description' => 'Search active OpenCart store products by keyword, model, or SKU.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'query' => ['type' => 'string', 'description' => 'Search keyword, model, or SKU'],
						'limit' => ['type' => 'integer', 'description' => 'Maximum number of products to return']
					],
					'required' => ['query']
				]
			];
		}

		if ((int)$this->config->get('module_mcpserver_tool_get_product')) {
			$tools[] = [
				'name'        => 'get_product',
				'description' => 'Get full product details, description, options, and attributes by product_id or sku.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_id' => ['type' => 'integer', 'description' => 'OpenCart product ID'],
						'sku'        => ['type' => 'string', 'description' => 'Product SKU']
					]
				]
			];
		}

		if ((int)$this->config->get('module_mcpserver_tool_check_stock')) {
			$tools[] = [
				'name'        => 'check_stock',
				'description' => 'Check live inventory quantity and stock status for one or more product IDs.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'product_ids' => [
							'type'        => 'array',
							'items'       => ['type' => 'integer'],
							'description' => 'List of product IDs to check'
						]
					],
					'required' => ['product_ids']
				]
			];
		}

		if ((int)$this->config->get('module_mcpserver_tool_get_order_status')) {
			$tools[] = [
				'name'        => 'get_order_status',
				'description' => 'Look up order status and tracking info. Requires both order_id and matching customer email.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'order_id' => ['type' => 'integer', 'description' => 'Order ID'],
						'email'    => ['type' => 'string', 'description' => 'Customer email address on the order']
					],
					'required' => ['order_id', 'email']
				]
			];
		}

		if ((int)$this->config->get('module_mcpserver_tool_create_cart_link')) {
			$tools[] = [
				'name'        => 'create_cart_link',
				'description' => 'Build a verified product summary, totals, and store cart/checkout URLs.',
				'inputSchema' => [
					'type'       => 'object',
					'properties' => [
						'items' => [
							'type'  => 'array',
							'items' => [
								'type'       => 'object',
								'properties' => [
									'product_id' => ['type' => 'integer'],
									'quantity'   => ['type' => 'integer']
								],
								'required' => ['product_id', 'quantity']
							]
						]
					],
					'required' => ['items']
				]
			];
		}

		return $tools;
	}

	/**
	 * Extract Bearer token from Authorization header across Apache/Nginx/FPM.
	 */
	private function extractBearerToken(): string {
		$header = '';

		if (!empty($this->request->server['HTTP_AUTHORIZATION'])) {
			$header = (string)$this->request->server['HTTP_AUTHORIZATION'];
		} elseif (!empty($this->request->server['REDIRECT_HTTP_AUTHORIZATION'])) {
			$header = (string)$this->request->server['REDIRECT_HTTP_AUTHORIZATION'];
		} elseif (function_exists('getallheaders')) {
			$headers = getallheaders();
			foreach ($headers as $key => $value) {
				if (strcasecmp((string)$key, 'Authorization') === 0) {
					$header = (string)$value;
					break;
				}
			}
		}

		if (preg_match('/^\s*Bearer\s+(.+)\s*$/i', $header, $matches)) {
			return trim($matches[1]);
		}

		return '';
	}

	/**
	 * Resolve client IP address.
	 */
	private function getClientIp(): string {
		return (string)($this->request->server['REMOTE_ADDR'] ?? '0.0.0.0');
	}

	/**
	 * Send an MCP tools/call result wrapped in MCP content array.
	 */
	private function sendToolResult(mixed $id, array $data, bool $is_error = false): void {
		$this->sendJsonRpcResult($id, [
			'content' => [
				[
					'type' => 'text',
					'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
				]
			],
			'isError' => $is_error
		]);
	}

	/**
	 * Send a JSON-RPC 2.0 success response.
	 */
	private function sendJsonRpcResult(mixed $id, array $result, int $http_status = 200): void {
		http_response_code($http_status);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	/**
	 * Send a JSON-RPC 2.0 error response.
	 */
	private function sendJsonRpcError(mixed $id, int $code, string $message, int $http_status = 400): void {
		http_response_code($http_status);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode([
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => [
				'code'    => $code,
				'message' => $message
			]
		], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}
}

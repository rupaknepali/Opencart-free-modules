<?php
/**
 * Catalog JSON-RPC 2.0 MCP Server endpoint for Agentic Commerce (OpenCart 3.0.5.1).
 * Route: index.php?route=extension/api/mcpserver
 */
class ControllerExtensionApiMcpserver extends Controller {
	const PROTOCOL_VERSION = '2024-11-05';
	const SERVER_NAME = 'webocreation-opencart-mcp';
	const SERVER_VERSION = '1.0.0';

	public function index() {
		$this->load->model('extension/api/mcpserver');
		$ip = $this->getClientIp();

		$method_http = isset($this->request->server['REQUEST_METHOD']) ? strtoupper($this->request->server['REQUEST_METHOD']) : '';
		if ($method_http !== 'POST') {
			$this->sendJsonRpcError(null, -32600, 'Method Not Allowed. Use HTTP POST with JSON-RPC 2.0.', 405);
			return;
		}

		if (!(int)$this->config->get('module_mcpserver_status')) {
			$this->model_extension_api_mcpserver->logRequest('system', $ip, 503, 'Module disabled');
			$this->sendJsonRpcError(null, -32000, 'MCP Server is currently disabled.', 503);
			return;
		}

		$expected_token = (string)$this->config->get('module_mcpserver_bearer_token');
		$provided_token = $this->extractBearerToken();

		if ($expected_token === '' || $provided_token === '' || !hash_equals($expected_token, $provided_token)) {
			$this->model_extension_api_mcpserver->logRequest('auth', $ip, 401, 'Invalid or missing Bearer token');
			$this->sendJsonRpcError(null, -32001, 'Unauthorized: invalid or missing Bearer token.', 401);
			return;
		}

		$rate_limit = max(1, (int)$this->config->get('module_mcpserver_rate_limit'));
		if (!$this->model_extension_api_mcpserver->checkRateLimit($ip, $rate_limit)) {
			$this->model_extension_api_mcpserver->logRequest('rate_limit', $ip, 429, 'Rate limit exceeded (' . $rate_limit . '/min)');
			$this->sendJsonRpcError(null, -32002, 'Too Many Requests: rate limit exceeded.', 429);
			return;
		}

		$raw = file_get_contents('php://input');
		$payload = json_decode((string)$raw, true);

		if (!is_array($payload) || (isset($payload['jsonrpc']) ? $payload['jsonrpc'] : '') !== '2.0' || empty($payload['method']) || !is_string($payload['method'])) {
			$this->model_extension_api_mcpserver->logRequest('parse', $ip, 400, 'Invalid JSON-RPC 2.0 payload');
			$this->sendJsonRpcError(isset($payload['id']) ? $payload['id'] : null, -32600, 'Invalid JSON-RPC 2.0 request.', 400);
			return;
		}

		$id = isset($payload['id']) ? $payload['id'] : null;
		$method = $payload['method'];
		$params = isset($payload['params']) && is_array($payload['params']) ? $payload['params'] : array();

		switch ($method) {
			case 'initialize':
				$this->model_extension_api_mcpserver->logRequest('initialize', $ip, 200, 'Client initialized');
				$this->sendJsonRpcResult($id, array(
					'protocolVersion' => self::PROTOCOL_VERSION,
					'capabilities'    => array(
						'tools' => array(
							'listChanged' => false
						)
					),
					'serverInfo'      => array(
						'name'    => self::SERVER_NAME,
						'version' => self::SERVER_VERSION
					)
				));
				return;

			case 'notifications/initialized':
				$this->model_extension_api_mcpserver->logRequest('notifications/initialized', $ip, 202, 'Initialized notification');
				http_response_code(202);
				$this->response->addHeader('Content-Type: application/json');
				$this->response->setOutput('');
				return;

			case 'tools/list':
				$tools = $this->getEnabledToolDefinitions();
				$this->model_extension_api_mcpserver->logRequest('tools/list', $ip, 200, count($tools) . ' tools listed');
				$this->sendJsonRpcResult($id, array('tools' => $tools));
				return;

			case 'tools/call':
				$tool_name = isset($params['name']) ? (string)$params['name'] : '';
				$arguments = isset($params['arguments']) && is_array($params['arguments']) ? $params['arguments'] : array();

				if ($tool_name === '') {
					$this->model_extension_api_mcpserver->logRequest('tools/call', $ip, 400, 'Missing tool name');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: tool name is required.', 400);
					return;
				}

				$this->handleToolCall($id, $tool_name, $arguments, $ip);
				return;

			default:
				$this->model_extension_api_mcpserver->logRequest($method, $ip, 404, 'Unknown method');
				$this->sendJsonRpcError($id, -32601, 'Method not found: ' . $method, 404);
				return;
		}
	}

	private function handleToolCall($id, $tool_name, $args, $ip) {
		$scope_map = array(
			'search_products'  => 'module_mcpserver_tool_search_products',
			'get_product'      => 'module_mcpserver_tool_get_product',
			'check_stock'      => 'module_mcpserver_tool_check_stock',
			'get_order_status' => 'module_mcpserver_tool_get_order_status',
			'create_cart_link' => 'module_mcpserver_tool_create_cart_link'
		);

		if (!isset($scope_map[$tool_name])) {
			$this->model_extension_api_mcpserver->logRequest($tool_name, $ip, 404, 'Unknown tool');
			$this->sendJsonRpcError($id, -32601, 'Unknown tool: ' . $tool_name, 404);
			return;
		}

		if (!(int)$this->config->get($scope_map[$tool_name])) {
			$this->model_extension_api_mcpserver->logRequest($tool_name, $ip, 403, 'Tool disabled in settings');
			$this->sendJsonRpcError($id, -32003, 'Tool "' . $tool_name . '" is disabled by store policy.', 403);
			return;
		}

		$currency = isset($this->session->data['currency']) ? $this->session->data['currency'] : (string)$this->config->get('config_currency');

		switch ($tool_name) {
			case 'search_products':
				$query_text = isset($args['query']) ? trim((string)$args['query']) : '';
				$max_cfg = (int)$this->config->get('module_mcpserver_max_results');
				$max_allowed = max(1, min(100, $max_cfg > 0 ? $max_cfg : 20));
				$limit = isset($args['limit']) ? min($max_allowed, max(1, (int)$args['limit'])) : $max_allowed;

				$rows = $this->model_extension_api_mcpserver->searchProducts($query_text, $limit);
				$results = array();

				foreach ($rows as $row) {
					$results[] = array(
						'product_id'      => (int)$row['product_id'],
						'sku'             => (string)$row['sku'],
						'model'           => (string)$row['model'],
						'name'            => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
						'price'           => (float)$row['price'],
						'formatted_price' => $this->currency->format((float)$row['price'], $currency),
						'quantity'        => (int)$row['quantity'],
						'stock_status'    => isset($row['stock_status']) ? (string)$row['stock_status'] : '',
						'url'             => $this->url->link('product/product', 'product_id=' . (int)$row['product_id'], true)
					);
				}

				$this->model_extension_api_mcpserver->logRequest('search_products', $ip, 200, 'query="' . $query_text . '" count=' . count($results));
				$this->sendToolResult($id, array('products' => $results, 'total' => count($results)));
				return;

			case 'get_product':
				$product_id = isset($args['product_id']) ? (int)$args['product_id'] : 0;
				$sku = isset($args['sku']) ? trim((string)$args['sku']) : '';

				if ($product_id <= 0 && $sku === '') {
					$this->model_extension_api_mcpserver->logRequest('get_product', $ip, 400, 'Missing product_id or sku');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: provide product_id or sku.', 400);
					return;
				}

				$product = $this->model_extension_api_mcpserver->getProduct($product_id, $sku);
				if (!$product) {
					$this->model_extension_api_mcpserver->logRequest('get_product', $ip, 404, 'Not found');
					$this->sendToolResult($id, array('error' => 'Product not found.'), true);
					return;
				}

				$data = array(
					'product_id'      => (int)$product['product_id'],
					'sku'             => (string)$product['sku'],
					'model'           => (string)$product['model'],
					'name'            => html_entity_decode((string)$product['name'], ENT_QUOTES, 'UTF-8'),
					'description'     => trim(strip_tags(html_entity_decode((string)$product['description'], ENT_QUOTES, 'UTF-8'))),
					'manufacturer'    => isset($product['manufacturer']) ? (string)$product['manufacturer'] : '',
					'price'           => (float)$product['price'],
					'formatted_price' => $this->currency->format((float)$product['price'], $currency),
					'quantity'        => (int)$product['quantity'],
					'stock_status'    => isset($product['stock_status']) ? (string)$product['stock_status'] : '',
					'url'             => $this->url->link('product/product', 'product_id=' . (int)$product['product_id'], true),
					'options'         => $product['options'],
					'attributes'      => $product['attributes']
				);

				$this->model_extension_api_mcpserver->logRequest('get_product', $ip, 200, 'product_id=' . (int)$product['product_id']);
				$this->sendToolResult($id, $data);
				return;

			case 'check_stock':
				$product_ids = isset($args['product_ids']) && is_array($args['product_ids']) ? $args['product_ids'] : array();
				if (!$product_ids) {
					$this->model_extension_api_mcpserver->logRequest('check_stock', $ip, 400, 'Missing product_ids');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: product_ids array is required.', 400);
					return;
				}

				$rows = $this->model_extension_api_mcpserver->checkStock($product_ids);
				$stock = array();
				foreach ($rows as $row) {
					$qty = (int)$row['quantity'];
					$active = (bool)$row['status'];
					$stock[] = array(
						'product_id'   => (int)$row['product_id'],
						'sku'          => (string)$row['sku'],
						'name'         => html_entity_decode((string)$row['name'], ENT_QUOTES, 'UTF-8'),
						'quantity'     => $qty,
						'in_stock'     => $active && $qty > 0,
						'stock_status' => isset($row['stock_status']) ? (string)$row['stock_status'] : ''
					);
				}

				$this->model_extension_api_mcpserver->logRequest('check_stock', $ip, 200, 'checked=' . count($stock));
				$this->sendToolResult($id, array('stock' => $stock));
				return;

			case 'get_order_status':
				$order_id = isset($args['order_id']) ? (int)$args['order_id'] : 0;
				$email = isset($args['email']) ? trim((string)$args['email']) : '';

				if ($order_id <= 0 || $email === '') {
					$this->model_extension_api_mcpserver->logRequest('get_order_status', $ip, 400, 'Missing order_id or email');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: both order_id and email are required.', 400);
					return;
				}

				$order = $this->model_extension_api_mcpserver->getOrderStatus($order_id, $email);
				if (!$order) {
					$this->model_extension_api_mcpserver->logRequest('get_order_status', $ip, 404, 'order_id=' . $order_id . ' mismatch/not found');
					$this->sendToolResult($id, array('error' => 'Order not found or email does not match.'), true);
					return;
				}

				$this->model_extension_api_mcpserver->logRequest('get_order_status', $ip, 200, 'order_id=' . $order_id);
				$this->sendToolResult($id, $order);
				return;

			case 'create_cart_link':
				$items = isset($args['items']) && is_array($args['items']) ? $args['items'] : array();
				if (!$items) {
					$this->model_extension_api_mcpserver->logRequest('create_cart_link', $ip, 400, 'Missing items');
					$this->sendJsonRpcError($id, -32602, 'Invalid params: items array is required.', 400);
					return;
				}

				$requested_ids = array();
				foreach ($items as $item) {
					if (!empty($item['product_id'])) {
						$requested_ids[] = (int)$item['product_id'];
					}
				}

				$products = $this->model_extension_api_mcpserver->getProductsByIds($requested_ids);
				$summary_items = array();
				$subtotal = 0.0;

				foreach ($items as $item) {
					$pid = isset($item['product_id']) ? (int)$item['product_id'] : 0;
					$qty = max(1, isset($item['quantity']) ? (int)$item['quantity'] : 1);

					if (!isset($products[$pid])) {
						continue;
					}

					$p = $products[$pid];
					$unit_price = (float)$p['price'];
					$line_total = $unit_price * $qty;
					$subtotal += $line_total;

					$summary_items[] = array(
						'product_id'           => $pid,
						'sku'                  => (string)$p['sku'],
						'name'                 => html_entity_decode((string)$p['name'], ENT_QUOTES, 'UTF-8'),
						'quantity'             => $qty,
						'available_quantity'   => (int)$p['quantity'],
						'unit_price'           => $unit_price,
						'formatted_unit_price' => $this->currency->format($unit_price, $currency),
						'line_total'           => $line_total,
						'formatted_line_total' => $this->currency->format($line_total, $currency),
						'product_url'          => $this->url->link('product/product', 'product_id=' . $pid, true)
					);
				}

				if (!$summary_items) {
					$this->model_extension_api_mcpserver->logRequest('create_cart_link', $ip, 404, 'No valid products found');
					$this->sendToolResult($id, array('error' => 'No valid active products found for the requested items.'), true);
					return;
				}

				$this->model_extension_api_mcpserver->logRequest('create_cart_link', $ip, 200, 'items=' . count($summary_items));
				$this->sendToolResult($id, array(
					'items'           => $summary_items,
					'subtotal'        => $subtotal,
					'formatted_total' => $this->currency->format($subtotal, $currency),
					'currency'        => $currency,
					'cart_url'        => $this->url->link('checkout/cart', '', true),
					'checkout_url'    => $this->url->link('checkout/checkout', '', true)
				));
				return;
		}
	}

	private function getEnabledToolDefinitions() {
		$tools = array();

		if ((int)$this->config->get('module_mcpserver_tool_search_products')) {
			$tools[] = array(
				'name'        => 'search_products',
				'description' => 'Search active OpenCart store products by keyword, model, or SKU.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'query' => array('type' => 'string', 'description' => 'Search keyword, model, or SKU'),
						'limit' => array('type' => 'integer', 'description' => 'Maximum number of products to return')
					),
					'required' => array('query')
				)
			);
		}

		if ((int)$this->config->get('module_mcpserver_tool_get_product')) {
			$tools[] = array(
				'name'        => 'get_product',
				'description' => 'Get full product details, description, options, and attributes by product_id or sku.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_id' => array('type' => 'integer', 'description' => 'OpenCart product ID'),
						'sku'        => array('type' => 'string', 'description' => 'Product SKU')
					)
				)
			);
		}

		if ((int)$this->config->get('module_mcpserver_tool_check_stock')) {
			$tools[] = array(
				'name'        => 'check_stock',
				'description' => 'Check live inventory quantity and stock status for one or more product IDs.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'product_ids' => array(
							'type'        => 'array',
							'items'       => array('type' => 'integer'),
							'description' => 'List of product IDs to check'
						)
					),
					'required' => array('product_ids')
				)
			);
		}

		if ((int)$this->config->get('module_mcpserver_tool_get_order_status')) {
			$tools[] = array(
				'name'        => 'get_order_status',
				'description' => 'Look up order status and tracking info. Requires both order_id and matching customer email.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'order_id' => array('type' => 'integer', 'description' => 'Order ID'),
						'email'    => array('type' => 'string', 'description' => 'Customer email address on the order')
					),
					'required' => array('order_id', 'email')
				)
			);
		}

		if ((int)$this->config->get('module_mcpserver_tool_create_cart_link')) {
			$tools[] = array(
				'name'        => 'create_cart_link',
				'description' => 'Build a verified product summary, totals, and store cart/checkout URLs.',
				'inputSchema' => array(
					'type'       => 'object',
					'properties' => array(
						'items' => array(
							'type'  => 'array',
							'items' => array(
								'type'       => 'object',
								'properties' => array(
									'product_id' => array('type' => 'integer'),
									'quantity'   => array('type' => 'integer')
								),
								'required' => array('product_id', 'quantity')
							)
						)
					),
					'required' => array('items')
				)
			);
		}

		return $tools;
	}

	private function extractBearerToken() {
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

	private function getClientIp() {
		return isset($this->request->server['REMOTE_ADDR']) ? (string)$this->request->server['REMOTE_ADDR'] : '0.0.0.0';
	}

	private function sendToolResult($id, $data, $is_error = false) {
		$this->sendJsonRpcResult($id, array(
			'content' => array(
				array(
					'type' => 'text',
					'text' => json_encode($data, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)
				)
			),
			'isError' => $is_error
		));
	}

	private function sendJsonRpcResult($id, $result, $http_status = 200) {
		http_response_code((int)$http_status);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'result'  => $result
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}

	private function sendJsonRpcError($id, $code, $message, $http_status = 400) {
		http_response_code((int)$http_status);
		$this->response->addHeader('Content-Type: application/json');
		$this->response->setOutput(json_encode(array(
			'jsonrpc' => '2.0',
			'id'      => $id,
			'error'   => array(
				'code'    => (int)$code,
				'message' => (string)$message
			)
		), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE));
	}
}

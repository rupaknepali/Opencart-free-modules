<?php
// Heading
$_['heading_title']            = 'Webocreation MCP Server';

// Text
$_['text_extension']           = 'Extensions';
$_['text_success']             = 'Success: You have modified Webocreation MCP Server settings!';
$_['text_success_token']       = 'Success: A new Bearer token has been generated and saved.';
$_['text_success_logs']        = 'Success: MCP audit logs have been cleared.';
$_['text_edit']                = 'Edit MCP Server Settings';
$_['text_enabled']             = 'Enabled';
$_['text_disabled']            = 'Disabled';
$_['text_tab_settings']        = 'Settings';
$_['text_tab_endpoint']        = 'Endpoint & Claude Desktop';
$_['text_tab_logs']            = 'Audit Log';
$_['text_info']                = 'Expose a JSON-RPC 2.0 Model Context Protocol (MCP) endpoint for AI shopping assistants with Bearer token auth, per-minute rate limiting, and scoped tools.';
$_['text_endpoint_info']       = 'Use the endpoint URL and Bearer token below to connect Claude Desktop, Cursor, or any MCP-compatible client.';
$_['text_claude_snippet']      = 'Claude Desktop Configuration (claude_desktop_config.json)';
$_['text_curl_example']        = 'Quick cURL Test (tools/list)';
$_['text_copy']                = 'Copy';
$_['text_copied']              = 'Copied!';
$_['text_rotate_confirm']      = 'Rotating the Bearer token will immediately invalidate the previous token. Continue?';
$_['text_clear_confirm']       = 'Clear all MCP audit log entries?';
$_['text_no_logs']             = 'No MCP requests have been logged yet.';
$_['text_tools_section']       = 'Enabled MCP Tools (Scope)';

// Entry
$_['entry_status']             = 'Status';
$_['entry_bearer_token']       = 'Bearer Token';
$_['entry_rate_limit']         = 'Rate Limit (req / min)';
$_['entry_max_results']        = 'Max Search Results';
$_['entry_tool_search']        = 'search_products';
$_['entry_tool_get_product']   = 'get_product';
$_['entry_tool_check_stock']   = 'check_stock';
$_['entry_tool_order_status']  = 'get_order_status';
$_['entry_tool_cart_link']     = 'create_cart_link';
$_['entry_endpoint_url']       = 'MCP Endpoint URL';

// Help
$_['help_bearer_token']        = '48-character hex secret sent in the Authorization: Bearer <token> header.';
$_['help_rate_limit']          = 'Maximum requests allowed per IP address per minute (1 - 10000).';
$_['help_max_results']         = 'Maximum number of products returned by search_products (1 - 100).';
$_['help_tool_search']         = 'Allow AI agents to search active products by keyword.';
$_['help_tool_get_product']    = 'Allow AI agents to fetch full product details, options, and attributes.';
$_['help_tool_check_stock']    = 'Allow AI agents to check live stock quantities for product IDs.';
$_['help_tool_order_status']   = 'Allow order status lookup. Requires both order_id and matching customer email. Disabled by default.';
$_['help_tool_cart_link']      = 'Allow AI agents to build verified product cart summaries and store links.';

// Column
$_['column_log_id']            = 'ID';
$_['column_tool_name']         = 'Method / Tool';
$_['column_ip']                = 'IP Address';
$_['column_status_code']       = 'HTTP Status';
$_['column_summary']           = 'Request Summary';
$_['column_created_at']        = 'Date';

// Button
$_['button_rotate_token']      = 'Rotate Token';
$_['button_clear_logs']        = 'Clear Logs';

// Error
$_['error_permission']         = 'Warning: You do not have permission to modify Webocreation MCP Server!';
$_['error_warning']            = 'Warning: Please check the form carefully for errors!';
$_['error_rate_limit']         = 'Rate limit must be an integer between 1 and 10000.';
$_['error_max_results']        = 'Max results must be an integer between 1 and 100.';
$_['error_bearer_token']       = 'Bearer token must be at least 16 characters long.';

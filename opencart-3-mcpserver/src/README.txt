Webocreation MCP Server — Agentic Commerce Endpoint (OpenCart 3.0.5.1)
==========================================================================

Version: 1.0.0
Author:  Rupak Nepali (webocreation.com)
Link:    https://webocreation.com/opencart-4-and-3-mcp-server-agentic-commerce/

Overview
--------
Exposes a JSON-RPC 2.0 Model Context Protocol (MCP) endpoint at:
  https://your-store.com/index.php?route=extension/api/mcpserver

AI agents (Claude Desktop, Cursor, custom MCP clients) authenticate with a
Bearer token and can invoke up to 5 scoped commerce tools:
  1. search_products   - Search active catalog products by keyword
  2. get_product       - Retrieve full product details, options, and attributes
  3. check_stock       - Check live quantity and stock status for product IDs
  4. get_order_status  - Look up order status (requires order_id + matching email)
  5. create_cart_link  - Build a verified product summary and store cart URL

Installation (OpenCart 3.0.5.1)
-------------------------------
1. Upload the contents of upload/ to your OpenCart 3 root directory (or zip
   upload/ as mcpserver.ocmod.zip and upload via Extensions -> Installer).
2. In OpenCart Admin, go to Extensions -> Extensions -> Modules.
3. Find "Webocreation MCP Server" and click the green Install (+) button.
4. Click Edit, enable the module, configure rate limits and allowed tools,
   and copy the Claude Desktop JSON snippet from the "Endpoint & Claude Desktop"
   tab.

Security Notes
--------------
- Zero core file edits.
- Bearer token comparison uses constant-time hash_equals().
- Per-IP, per-minute rate limiting is enforced via oc_mcp_rate_limit.
- All MCP requests and tool calls are logged to oc_mcp_audit_log.
- get_order_status is disabled by default and requires both order_id and
  matching customer email.

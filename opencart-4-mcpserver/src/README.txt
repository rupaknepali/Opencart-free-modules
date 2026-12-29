Webocreation MCP Server — Agentic Commerce Endpoint (OpenCart 4.1.0.4)
==========================================================================

Version: 1.0.0
Author:  Rupak Nepali (webocreation.com)
Link:    https://webocreation.com/opencart-4-and-3-mcp-server-agentic-commerce/

Overview
--------
Exposes a JSON-RPC 2.0 Model Context Protocol (MCP) endpoint at:
  https://your-store.com/index.php?route=extension/mcpserver/api/mcp

AI agents (Claude Desktop, Cursor, custom MCP clients) authenticate with a
Bearer token and can invoke up to 5 scoped commerce tools:
  1. search_products   - Search active catalog products by keyword
  2. get_product       - Retrieve full product details, options, and attributes
  3. check_stock       - Check live quantity and stock status for product IDs
  4. get_order_status  - Look up order status (requires order_id + matching email)
  5. create_cart_link  - Build a verified product summary and store cart URL

Installation (OpenCart 4.1.0.4)
-------------------------------
1. Zip the contents of src/ so install.json is at the archive root as
   mcpserver.ocmod.zip (or upload the prebuilt mcpserver.ocmod.zip).
2. In OpenCart Admin, go to Extensions -> Installer and upload mcpserver.ocmod.zip.
3. Click the green Install button next to "Webocreation MCP Server — Agentic Commerce Endpoint".
4. Go to Extensions -> Extensions -> Modules, find "Webocreation MCP Server",
   and click Install, then Edit.
5. Enable the module, configure rate limits and allowed tools, and copy the
   Claude Desktop JSON snippet from the "Endpoint & Claude Desktop" tab.

Security Notes
--------------
- Zero core file edits.
- Bearer token comparison uses constant-time hash_equals().
- Per-IP, per-minute rate limiting is enforced via oc_mcp_rate_limit.
- All MCP requests and tool calls are logged to oc_mcp_audit_log.
- get_order_status is disabled by default and requires both order_id and
  matching customer email.

Quick Order Form for OpenCart 3.0.x
=================================
Guide: https://webocreation.com/opencart-quick-order-form/

Adds a Quick Order page: customers type or paste product codes (model, SKU, EAN, UPC or MPN) with quantities
and add everything to the cart in one click.

Install
1. Extensions > Installer: upload quickorder.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Quick Order Form", then edit it.
3. Set Status to Enabled, choose which product fields codes are matched against, and Save.
4. Link to the page (the address is on the settings page), for example from an information page or menu.
   Logged-in customers also get a Quick order link on My Account.

Products that need options (size, color) or a subscription profile are not added: the row links to the product
page. Minimum quantity and stock rules are the same as in the cart.
No core files are changed (one event, no OCMOD modification, no database tables).
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.

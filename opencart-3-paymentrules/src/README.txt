Payment Method Rules for OpenCart 3.0.x
=======================================
Show a payment method only when the checkout matches your rule: customer group, cart sub-total
(minimum and maximum), chosen shipping method, and "hide when the cart has products from these categories".

Install
1. Extensions > Installer: upload paymentrules.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Payment Method Rules", then edit it.
3. Set Status to Enabled, click "Add rule", pick a payment method and fill in the conditions you need. Save.

A payment method with a rule is offered only when every filled-in condition matches.
Payment methods without a rule are left alone.
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.
Guide: https://webocreation.com/opencart-payment-method-rules/
No core files are changed and no OCMOD modification is needed (one event).

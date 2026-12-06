Payment Method Rules for OpenCart 4.x
=====================================
Show a payment method only when the checkout matches your rule: customer group, cart sub-total
(minimum and maximum), chosen shipping method, and "hide when the cart has products from these categories".
Examples: Cash on Delivery only under $200, Bank Transfer only for Wholesale customers,
Cash on Delivery only with Store Pickup.

Install
1. Extensions > Installer: upload paymentrules.ocmod.zip and click the green + button.
2. Extensions > Extensions > choose Modules: install "Payment Method Rules", then edit it.
3. Turn Status on, click "Add rule", pick a payment method and fill in the conditions you need. Save.

A payment method with a rule is offered only when every filled-in condition matches.
Payment methods without a rule are left alone. No core files are changed (one event).
Tested on OpenCart 4.1.0.4 (PHP 8.3).
Guide: https://webocreation.com/opencart-payment-method-rules/

Prime Membership for OpenCart 3.0.x (tested on 3.0.5.1, PHP 7.3+)
==================================================================
Webocreation - https://webocreation.com/opencart-prime-membership/

Paid memberships (1 month, 3 months, 1 year or your own plans). Members get, for as long as the
membership lasts:
- Prime shipping: free shipping or a flat rate above a cart total, or any rate you set, optionally
  as the only shipping method
- Member discounts on all products, chosen categories or chosen products
- Payment methods only for members, or members see only the payment methods you pick
- Member-only coupons and welcome / renewal reward points
- Emails when the membership starts, renews, is about to expire (default 7 days before) and ends
- The same messages on WhatsApp or Viber, if the customer chose an app (plus optional order
  status messages): WhatsApp Cloud API, Twilio, Vonage (WhatsApp and Viber) or your own webhook

Install
1. Extensions > Installer > Upload primemember.ocmod.zip (no Modifications refresh needed: there
   is no install.xml).
2. Extensions > Extensions > Modules > Prime Membership > Install (+), then Edit.
   Installing also adds:
   - the "Prime Members" customer group
   - three starter plans (each sold as a product that needs no shipping)
   - Extensions > Extensions > Shipping > Prime Member Shipping (free over 50 by default)
   - Extensions > Extensions > Order Totals > Prime Member Discount
   - the page index.php?route=extension/account/prime
3. Set the plans, discounts, payment and coupons, switch Status on and Save.

Reminders and expiry
OpenCart 3 has no cron system, so the module checks for reminders and expired memberships at most
every 15 minutes while customers browse the store. For exact timing on a quiet store, call the
cron URL shown on the General tab from a server cron job, e.g. every hour:
  0 * * * * curl -s "https://example.com/index.php?route=extension/event/primemember/cron&key=..."

No core files are changed: everything runs through events (no OCMOD XML).

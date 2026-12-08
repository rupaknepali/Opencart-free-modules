Prime Membership for OpenCart 4.1 (4.1.0.4)
==========================================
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
1. Extensions > Installer > Upload primemember.ocmod.zip, then click Install (+).
2. Extensions > Extensions > Modules > Prime Membership > Install (+), then Edit.
   Installing also adds:
   - the "Prime Members" customer group
   - three starter plans (each sold as a product that needs no shipping)
   - Extensions > Shipping > Prime Member Shipping (free over 50 by default)
   - Extensions > Order Totals > Prime Member Discount
   - an hourly cron job and the page index.php?route=extension/primemember/account/prime
3. Set the plans, discounts, payment and coupons, switch Status on and Save.

How a membership starts
- The customer opens the membership page (link on My Account, product pages and the cart), picks a
  plan, and checks out like any order (logged in: plans can't be bought as a guest).
- When the order reaches an activation status (default: the complete order statuses) the
  customer becomes a member and moves to the Prime Members customer group. Buying again extends the
  membership from the current end date.
- You can also add or extend members yourself on the Members tab.
- When it ends, the customer goes back to their previous group and the benefits pause.

No core files are changed: everything runs through events, a startup action and a cron job.

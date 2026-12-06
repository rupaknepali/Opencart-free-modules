Refer a Friend for OpenCart 4.x
===============================
Customers share a personal link from My Account > Refer a Friend. A friend who creates an account
through the link gets a one-time coupon (already applied to the cart). When the friend's first order
reaches a reward status (Complete by default), the referrer gets store credit or reward points.

Install
1. Extensions > Installer: upload referafriend.ocmod.zip and click the green + button.
2. Extensions > Extensions > choose Modules: install "Refer a Friend", then edit it.
3. Turn Status on, set the friend's discount and the referrer's reward. Save.
4. Make sure Extensions > Extensions > Order Totals > Coupon (and Store Credit or Reward Points) are enabled.

No core files are changed (one startup action and four events). Uninstalling removes the referral records;
coupons, store credit and reward points that were already given stay in OpenCart.
Tested on OpenCart 4.1.0.4 (PHP 8.3).
Guide: https://webocreation.com/opencart-refer-a-friend/

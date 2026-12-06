Refer a Friend for OpenCart 3.0.x
=================================
Customers share a personal link from My Account > Refer a Friend. A friend who creates an account
through the link gets a one-time coupon (already applied to the cart). When the friend's first order
reaches a reward status (Complete by default), the referrer gets store credit or reward points.

Install
1. Extensions > Installer: upload referafriend.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Refer a Friend", then edit it.
3. Set Status to Enabled, set the friend's discount and the referrer's reward. Save.
4. Make sure Extensions > Extensions > Order Totals > Coupon (and Store Credit or Reward Points) are enabled.

No core files are changed and no OCMOD modification is needed (four events). Uninstalling removes the
referral records; coupons, store credit and reward points that were already given stay in OpenCart.
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.
Guide: https://webocreation.com/opencart-refer-a-friend/

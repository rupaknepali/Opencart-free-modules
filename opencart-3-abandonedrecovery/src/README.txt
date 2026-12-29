Webocreation Abandoned Checkout Recovery for OpenCart 3.0.5.1
==============================================================

Captures guest and customer checkout emails non-blockingly via JavaScript,
stores cart snapshots in oc_abandoned_checkout, and sends HMAC-SHA256 signed
one-click cart restoration links with optional auto-generated single-use coupons.

Installation:
1. Upload the contents of the upload/ directory to your OpenCart 3.0.5.1
   store root (or upload abandonedrecovery.ocmod.zip in Extensions -> Installer).
2. Click Install next to "Abandoned Checkout Recovery" in
   Extensions -> Extensions -> Modules.
3. Edit the module, enable Status, review your Secret Key, Delay (Minutes),
   Coupon Discount (%), and Email Subject, then click Save.

Cron Setup (Optional Automatic Reminders):
Schedule a cron job every 15 minutes to call the Cron URL shown on the module
settings page:
  */15 * * * * curl -s "https://yourstore.com/index.php?route=extension/module/abandonedrecovery/cron&key=YOUR_SECRET_KEY" >/dev/null 2>&1

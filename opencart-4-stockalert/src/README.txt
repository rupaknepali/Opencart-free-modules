Low Stock Alerts for OpenCart 4.x
=================================
Emails you when an order takes a product (or an option such as a size) down to your threshold, and can send
a daily report of everything that is running low. The settings page also lists what is low right now.

Install
1. Extensions > Installer: upload stockalert.ocmod.zip and click the green + button.
2. Extensions > Extensions > choose Modules: install "Low Stock Alerts", then edit it.
3. Turn Status on, set the threshold and who gets the emails. Save.
4. Store email must work: System > Settings > your store > Mail.
5. Optional daily report: copy the report URL from the settings page into your server's cron, e.g.
   0 8 * * * curl -s "https://your-store.com/index.php?route=extension/stockalert/module/stockalert.digest&key=..." > /dev/null

Only products and option values with Subtract Stock = Yes are checked. Each item is emailed once and alerts
again after it is restocked above the threshold. No core files are changed (one event).
Tested on OpenCart 4.1.0.4 (PHP 8.3).
Guide: https://webocreation.com/opencart-low-stock-alerts/

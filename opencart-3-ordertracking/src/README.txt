Order Tracking for OpenCart 3.0.x - free extension by Webocreation
https://webocreation.com/opencart-4-order-tracking-numbers/
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.

Adds carrier tracking numbers to orders. On Sales > Orders > (order) pick the carrier, paste the
tracking number and click Add tracking: the number is saved, an order history entry with the
tracking link is added and the customer is emailed (OpenCart's own order history email).
Customers see a "Track package" button in My Account > Order History > (order).

Install: Extensions > Installer, upload ordertracking.ocmod.zip. Then Extensions > Extensions > choose Modules:
Install Order Tracking, Edit, turn Status on and save. User groups that can modify Sales > Orders
get access to the tracking calls when you install.
Carriers and their tracking links are editable; {tracking} is replaced with the number.
Uninstalling keeps the oc_order_tracking table so tracking numbers aren't lost.
No core files are changed and no OCMOD modification is needed (OpenCart events only).
Free to use and modify. No attribution required. More free extensions: https://webocreation.com

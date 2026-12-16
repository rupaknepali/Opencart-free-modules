Login Attempt Limiter for OpenCart 3.0.x
========================================
Guide: https://webocreation.com/opencart-login-attempt-limiter/

OpenCart 3 counts failed logins per username (admin) and per email address (customers), so one IP address
can keep trying new names. This extension locks an IP address out of the admin login and the customer login
after too many failed attempts within a time window, and emails you when it happens.

Install
1. Extensions > Installer: upload loginguard.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Login Attempt Limiter", then edit it.
3. Keep "Read the IP address from" on "Direct connection" unless the store is behind Cloudflare or your own
   proxy. Add your office IP to the whitelist, set Status to Enabled and Save.

No core files are changed (eight events, two tables, no OCMOD modification). Uninstalling removes them.
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.

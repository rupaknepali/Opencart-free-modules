Login Attempt Limiter for OpenCart 4.1.x
========================================
Guide: https://webocreation.com/opencart-login-attempt-limiter/

OpenCart 4.1 has no limit on failed admin logins, and the customer login only counts attempts per email
address. This extension locks an IP address out of the admin login and the customer login after too many
failed attempts within a time window, and emails you when it happens.

Install
1. Extensions > Installer: upload loginguard.ocmod.zip and click Install.
2. Extensions > Extensions > choose Modules: install "Login Attempt Limiter", then edit it.
3. Check "Read the IP address from": keep "Direct connection" unless the store is behind Cloudflare or your
   own proxy. Add your office IP to the whitelist, set Status on and Save.

No core files are changed (four events, two tables, no OCMOD modification). Uninstalling removes them.
Tested on OpenCart 4.1.0.4 (PHP 8.3).

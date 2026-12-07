Auto-Cancel Unpaid Orders for OpenCart 4.1.0.4
==============================================
Guide: https://webocreation.com/opencart-auto-cancel-unpaid-orders/

Orders paid by bank transfer, cheque or another offline method often stay Pending forever. This extension
adds a payment reminder to the order history (emailed to the customer) after a few days, and cancels the
order if it is still unpaid later. Cancelling uses OpenCart's own order history, so stock is returned.

Install
1. Extensions > Installer: upload unpaidcancel.ocmod.zip and click the green + button.
2. Extensions > Extensions > Modules: install "Auto-Cancel Unpaid Orders", then Edit.
3. Choose the payment methods and the unpaid status (Pending), the reminder and cancel days. Turn Status on, Save.
4. Check "Due now" on the settings page before the first run.
5. Best: call the cron URL from the settings page every hour. Without cron it runs at most once an hour
   when someone visits the store.

No core files are changed (one event, one table for the log). Uninstalling removes the event, the log and the settings.

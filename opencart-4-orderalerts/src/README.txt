Telegram & Slack Order Alerts for OpenCart 4.1.0.4
==================================================

Posts every new order, and the order status changes you choose, to a Telegram chat and/or a Slack channel.

Install
1. Extensions > Installer > Upload orderalerts.ocmod.zip, then click Install (green +).
2. Extensions > Extensions > choose Modules > Telegram & Slack Order Alerts > Install, then Edit.
3. Fill in the Telegram bot token and chat ID and/or the Slack webhook URL, click "Send test message",
   switch Status on and Save.

How it works
- Two events on catalog/model/checkout/order.addHistory (before and after). An order whose status goes
  from 0 (missing order) to any status is a new order. Admin status changes in OpenCart 4 also go through
  this model, so they are caught too.
- No core files are changed. Uninstalling removes the events and the log table.

Notes
- Messages are sent during the request with a 3 second connect and 5 second total timeout per channel.
- Customer details go to Telegram or Slack. Email and phone are off by default.

More: https://webocreation.com/opencart-telegram-slack-order-alerts/

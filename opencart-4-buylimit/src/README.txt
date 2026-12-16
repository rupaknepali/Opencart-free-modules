Purchase Limit per Customer for OpenCart 4.1.0.4
================================================

Limits how many units of a product one customer can buy in a number of days, for example 2 every 30 days.

Install
1. Extensions > Installer > Upload buylimit.ocmod.zip, then click Install (green +).
2. Extensions > Extensions > choose Modules > Purchase Limit per Customer > Install, then Edit.
3. Add a limit (product, units, days), switch Status on and Save.

Where it is checked
- Adding to the cart and raising a cart quantity: the shopper sees an error and the cart is not changed.
- The checkout confirm step: the payment button is replaced with a message.
- The payment confirm call of any payment extension, so the limit can't be skipped.

Counting
- Orders in the window are matched by customer account and by email (lower case).
- Every order status above 0 counts, except the statuses you tick (Canceled, Refunded and similar by default).
- A guest's email is only known once they type it at checkout, so a guest's earlier orders count from the
  confirm step, not when adding to the cart.

No core files are changed. Uninstalling removes the events and the rules table.

More: https://webocreation.com/opencart-purchase-limit-per-customer/

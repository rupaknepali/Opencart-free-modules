Purchase Limit per Customer for OpenCart 3.0.5.1
================================================

Limits how many units of a product one customer can buy in a number of days, for example 2 every 30 days.

Install
1. Extensions > Installer > Upload buylimit.ocmod.zip.
2. Extensions > Extensions > choose Modules > Purchase Limit per Customer > Install, then Edit.
3. Add a limit (product, units, days), set Status to Enabled and Save.

Where it is checked
- Adding to the cart on the product page and raising a quantity on the cart page: the shopper sees a message
  and the cart is not changed. (The default theme's category and search pages ignore cart errors, so an add
  there simply doesn't happen.)
- The checkout confirm step: the payment button is replaced with a message.
- The payment confirm call of any payment extension, so the limit can't be skipped.

Counting
- Orders in the window are matched by customer account and by email (lower case).
- Every order status above 0 counts, except the statuses you tick (Canceled, Refunded and similar by default).
- A guest's email is only known once they type it at checkout, so a guest's earlier orders count from the
  confirm step, not when adding to the cart.

No core files are changed. Uninstalling removes the events and the rules table.

More: https://webocreation.com/opencart-purchase-limit-per-customer/

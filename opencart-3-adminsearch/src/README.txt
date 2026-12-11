Admin Global Search for OpenCart 3.0.5.1
https://webocreation.com/opencart-admin-global-search/

A search box in the admin header. Type a name, email, phone number, order ID, product model,
SKU, UPC, EAN, JAN, ISBN, MPN or coupon code and pick a result to open it. Press / or Ctrl+K
(Cmd+K on a Mac) on any admin page to jump to the box. Arrow keys move, Enter opens, Esc closes.

Install
1. Extensions > Installer > Upload adminsearch.ocmod.zip.
2. Extensions > Extensions > choose Modules > Admin Global Search > Install, then Edit.
3. Set Status to Enabled, pick the groups to search and Save. Reload any admin page.
No Modifications refresh is needed: there is no install.xml.

Who can use it
User groups with Access permission for extension/module/adminsearch see the box
(System > Users > User Groups). Each user only gets result groups their group may open:
orders need access to sale/order, customers to customer/customer, products to catalog/product,
categories to catalog/category, coupons to marketing/coupon, information pages to
catalog/information.

Notes
- One event (admin/view/common/header/after). No core files are changed and no tables are added.
- Searching starts after 2 characters; a single digit only looks up an order ID.
- Orders with status "missing" (order_status_id 0) are left out.

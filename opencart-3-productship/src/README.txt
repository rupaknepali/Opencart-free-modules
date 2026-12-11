Per-Product Shipping for OpenCart 3.0.5.1
https://webocreation.com/opencart-per-product-shipping/

A shipping method that adds up a shipping cost set on each product. Per product you can enter
the cost of the first unit and, optionally, a lower cost for each extra unit.

Install
1. Extensions > Installer > Upload productship.ocmod.zip. (No install.xml, so no Modifications refresh.)
2. Extensions > Extensions > choose Shipping > Per-Product Shipping > Install, then Edit.
3. Enter the default cost, handling fee and other settings, switch Status on and Save.
4. Catalog > Products > Edit > Data tab: under Requires Shipping enter "Shipping cost" and,
   if you like, "Each extra unit". Save the product.

How the cost is worked out
- Each product: first unit = Shipping cost, every further unit = Each extra unit (empty = same).
  The same product with different options counts as one product.
- Products without their own cost use the default cost for every unit.
- Products with Requires Shipping switched off add nothing.
- The handling fee is added once per order. From the "Free shipping from" subtotal the method
  costs nothing.

Notes
- Events only: admin/view/catalog/product_form/after, admin/model/catalog/product/addProduct/after,
  editProduct/after, copyProduct/before and /after, deleteProduct/after.
- The amounts are checked in the browser when you save a product. A wrong amount that gets past
  that check is ignored and the product keeps its old cost.
- Costs are stored in the table oc_productship (product_id, cost, additional). Uninstalling keeps
  the table so a reinstall keeps your costs. To remove it: DROP TABLE oc_productship;
- Costs are in the store's default currency and converted at checkout like other shipping methods.

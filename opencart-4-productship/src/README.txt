Per-Product Shipping for OpenCart 4.1.0.4
https://webocreation.com/opencart-per-product-shipping/

A shipping method that adds up a shipping cost set on each product. Per product you can enter
the cost of the first unit and, optionally, a lower cost for each extra unit.

Install
1. Extensions > Installer > Upload productship.ocmod.zip, then click Install (+).
2. Extensions > Extensions > choose Shipping > Per-Product Shipping > Install, then Edit.
3. Enter the default cost, handling fee and other settings, switch Status on and Save.
4. Catalog > Products > Edit > Data tab: under Requires Shipping enter "Shipping cost" and,
   if you like, "Each extra unit". Save the product.

How the cost is worked out
- Each product: first unit = Shipping cost, every further unit = Each extra unit (empty = same).
  The same product with different options counts as one product.
- Products without their own cost use the default cost for every unit. Variants without their
  own cost use the master product's cost.
- Products with Requires Shipping switched off add nothing.
- The handling fee is added once per order. From the "Free shipping from" subtotal the method
  costs nothing.

Notes
- Events only: admin/view/catalog/product_form/after, admin/controller/catalog/product.save/before
  and /after, admin/model/catalog/product.copyProduct/after and deleteProduct/after.
- Costs are stored in the table oc_productship (product_id, cost, additional). Uninstalling keeps
  the table so a reinstall keeps your costs. To remove it: DROP TABLE oc_productship;
- Costs are in the store's default currency and converted at checkout like other shipping methods.

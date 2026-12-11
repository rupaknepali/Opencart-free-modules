<?php
// Heading
$_['heading_title']                = 'Per-Product Shipping';

// Text
$_['text_extension']               = 'Extensions';
$_['text_success']                 = 'Success: You have modified Per-Product Shipping!';
$_['text_edit']                    = 'Edit Per-Product Shipping';
$_['text_info']                    = 'Set a shipping cost on each product in Catalog > Products > Edit > Data, under Requires Shipping: one cost for the first unit and, if you like, a lower cost for each extra unit. At checkout the costs of all products in the cart are added up.';
$_['text_products']                = 'Products with their own cost';
$_['text_no_products']             = 'No product has its own cost yet. All products use the default cost.';
$_['text_showing']                 = 'Showing %d of %d.';
$_['text_same']                    = 'same';
$_['text_no_shipping']             = 'Requires Shipping is off: not charged';
$_['text_variant']                 = 'variant';
$_['text_example']                 = 'Example: a product with cost 5.00 and extra unit 1.50, bought 3 times, adds 5.00 + 1.50 + 1.50 = 8.00. Products with Requires Shipping switched off add nothing.';

// Column
$_['column_product']               = 'Product';
$_['column_model']                 = 'Model';
$_['column_cost']                  = 'First unit';
$_['column_additional']            = 'Each extra unit';

// Entry
$_['entry_default']                = 'Default cost per unit';
$_['entry_handling']               = 'Handling fee per order';
$_['entry_free']                   = 'Free shipping from';
$_['entry_tax_class']              = 'Tax Class';
$_['entry_geo_zone']               = 'Geo Zone';
$_['entry_status']                 = 'Status';
$_['entry_sort_order']             = 'Sort Order';
$_['entry_product_cost']           = 'Shipping cost';
$_['entry_product_additional']     = 'Each extra unit';

// Help
$_['help_default']                 = 'For products without their own cost, charged for every unit. Leave empty or 0 to ship those products free.';
$_['help_handling']                = 'Added once to every order that has at least one product to ship. Leave empty for none.';
$_['help_free']                    = 'Order subtotal from which this method costs nothing. Leave empty for never.';
$_['help_product']                 = 'Per-Product Shipping: the first unit costs "Shipping cost", every further unit of this product "Each extra unit" (empty = the same as the first). Leave both empty to use the default cost.';
$_['help_variant']                 = 'Per-Product Shipping: leave both empty to use the cost of the master product.';

// Error
$_['error_permission']             = 'Warning: You do not have permission to modify Per-Product Shipping!';
$_['error_warning']                = 'Warning: Please check the form carefully for errors!';
$_['error_amount']                 = 'Enter an amount of 0 or more, with a dot for decimals, or leave it empty.';

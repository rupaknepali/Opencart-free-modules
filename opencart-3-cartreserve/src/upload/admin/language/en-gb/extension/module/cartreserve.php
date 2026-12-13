<?php
// Heading
$_['heading_title']        = 'Cart Stock Reservation';

// Text
$_['text_extension']       = 'Extensions';
$_['text_enabled']         = 'Enabled';
$_['text_disabled']        = 'Disabled';
$_['text_success']         = 'Success: You have modified Cart Stock Reservation!';
$_['text_edit']            = 'Edit Cart Stock Reservation';
$_['text_info']            = 'When a shopper adds a low-stock product to the cart, those units are held for them for a few minutes. Other shoppers can only add what is left, and checkout respects the holds. The cart shows a countdown to the real end of the hold.';
$_['text_holds']           = 'Holds right now';
$_['text_no_holds']        = 'No products are reserved right now.';
$_['text_guest']           = 'Guest';
$_['text_released']        = 'The hold has ended. The product stays in the shopper\'s cart.';
$_['text_how']             = 'Holds count per product, all options together. They do not change the stock in your catalog: an order still takes the stock in the usual way.';

// Column
$_['column_product']       = 'Product';
$_['column_quantity']      = 'Held';
$_['column_stock']         = 'In stock';
$_['column_shopper']       = 'Shopper';
$_['column_left']          = 'Ends in';

// Entry
$_['entry_status']         = 'Status';
$_['entry_minutes']        = 'Hold for (minutes)';
$_['entry_threshold']      = 'Only when stock is at or below';
$_['entry_show_cart']      = 'Show the countdown in the cart';
$_['entry_show_product']   = 'Show "in other carts" on the product page';

// Help
$_['help_minutes']         = 'Adding more of the product starts a new hold time; lowering the quantity keeps it.';
$_['help_threshold']       = '0 holds every product that subtracts stock. 10 means only products with 10 or fewer in stock.';

// Button
$_['button_release']       = 'End hold';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify Cart Stock Reservation!';
$_['error_minutes']        = 'Enter 1 to 120 minutes.';
$_['error_threshold']      = 'Enter 0 or more.';

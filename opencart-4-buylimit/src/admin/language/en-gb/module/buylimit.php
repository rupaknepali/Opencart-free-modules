<?php
// Heading
$_['heading_title']      = 'Purchase Limit per Customer';

// Text
$_['text_extension']     = 'Extensions';
$_['text_success']       = 'Success: You have modified Purchase Limit per Customer!';
$_['text_edit']          = 'Edit Purchase Limit per Customer';
$_['text_info']          = 'Limit how many units of a product one customer can buy in a number of days, for example 2 every 30 days. Orders are matched by customer account and by email, so a guest checkout with the same email counts too.';
$_['text_rules']         = 'Limits';
$_['text_add_rule']      = 'Add a limit';
$_['text_rule']          = '%s every %s days';
$_['text_ordered']       = '%s units by %s customers in the window';
$_['text_no_rules']      = 'No limits yet. Add one below.';
$_['text_rule_added']    = 'Success: The limit has been saved!';
$_['text_rule_deleted']  = 'Success: The limit has been removed!';

// Column
$_['column_product']     = 'Product';
$_['column_limit']       = 'Limit';
$_['column_ordered']     = 'Ordered';

// Entry
$_['entry_status']       = 'Status';
$_['entry_notice']       = 'Show the limit on the product page';
$_['entry_ignore']       = 'Don\'t count orders with status';
$_['entry_product']      = 'Product';
$_['entry_quantity']     = 'Units';
$_['entry_days']         = 'Every (days)';

// Help
$_['help_notice']        = 'Adds "Limit 2 per customer every 30 days" next to the stock status.';
$_['help_ignore']        = 'Orders with these statuses don\'t use up the limit. Every other status above 0 does, including Pending, so unpaid orders can\'t be stacked.';

// Button
$_['button_add_rule']    = 'Save limit';

// Error
$_['error_permission']   = 'Warning: You do not have permission to modify Purchase Limit per Customer!';
$_['error_product']      = 'Choose a product from the list.';
$_['error_quantity']     = 'Enter at least 1 unit.';
$_['error_days']         = 'Enter 1 to 3650 days.';

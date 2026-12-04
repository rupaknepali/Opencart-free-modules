<?php
// Heading
$_['heading_title']        = 'Postcode Delivery Checker';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: Postcode Delivery Checker settings saved!';
$_['text_edit']            = 'Edit Postcode Delivery Checker';
$_['text_rules']           = 'Delivery areas';
$_['text_rules_help']      = 'Rules are checked from top to bottom and the first match wins, so put small, fast areas above wide ones.';
$_['text_box']             = 'Product page box';
$_['text_default_title']   = 'Check delivery to your area';
$_['text_default_rule_1']  = 'Good news: we deliver to {postcode} in 1-2 business days.';
$_['text_default_rule_2']  = 'We deliver to {postcode} in 3-5 business days.';
$_['text_default_fail']    = 'Sorry, we don\'t deliver to {postcode} yet.';

// Column
$_['column_postcodes']     = 'Postcodes';
$_['column_message']       = 'Message shown';

// Entry
$_['entry_status']         = 'Status';
$_['entry_title']          = 'Box title';
$_['entry_fail']           = 'Not delivered message';
$_['entry_shipping_only']  = 'Only on shipped products';
$_['entry_remember']       = 'Remember the postcode';

// Button
$_['button_rule_add']      = 'Add area';
$_['button_remove']        = 'Remove';

// Help
$_['help_postcodes']       = 'Separate with commas or new lines. 10001 is one postcode, 10001-10099 is a numeric range, 112* is every postcode that starts with 112 and SW1* works for UK-style postcodes. Spaces and letter case are ignored.';
$_['help_message']         = '{postcode} is replaced with the postcode the shopper typed.';
$_['help_shipping_only']   = 'Hide the box on products that have "Requires Shipping" set to No, such as downloads and gift cards.';
$_['help_remember']        = 'Keep the last postcode in the shopper\'s browser and check it again on every product page they open.';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify Postcode Delivery Checker!';
$_['error_postcodes']      = 'Enter at least one postcode, range or prefix.';
$_['error_message']        = 'Enter the message shoppers see for these postcodes.';
$_['error_rules']          = 'Add at least one delivery area before you turn the checker on.';

<?php
// Heading
$_['heading_title']        = 'Payment Method Rules';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: You have modified Payment Method Rules!';
$_['text_edit']            = 'Edit Payment Method Rules';
$_['text_info']            = 'A payment method with a rule is only offered at checkout when every condition of the rule matches. Leave a condition empty to ignore it. Payment methods without a rule are not changed.';
$_['text_rule']            = 'Rule %s';
$_['text_any']             = 'Any';
$_['text_select']          = '--- Choose a payment method ---';
$_['text_no_rules']        = 'No rules yet. Click "Add rule" to create one.';
$_['text_ctrl']            = 'Hold Ctrl (Cmd on a Mac) to choose more than one. None chosen = any.';

// Entry
$_['entry_status']         = 'Status';
$_['entry_payment']        = 'Payment method';
$_['entry_customer_group'] = 'Only for customer groups';
$_['entry_total']          = 'Only when the cart sub-total is';
$_['entry_total_min']      = 'at least';
$_['entry_total_max']      = 'at most';
$_['entry_shipping']       = 'Only with shipping methods';
$_['entry_category']       = 'Hide when the cart has products from';
$_['entry_note']           = 'Admin note';

// Help
$_['help_total']           = 'Sub-total before shipping and taxes, in your default currency. Leave empty for no limit.';
$_['help_shipping']        = 'Checked only when the cart needs shipping.';
$_['help_note']            = 'Only shown here, for example "COD only for local orders under $200".';

// Button
$_['button_rule_add']      = 'Add rule';
$_['button_rule_remove']   = 'Remove rule';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify Payment Method Rules!';
$_['error_warning']        = 'Warning: Please check the rules for errors!';
$_['error_payment']        = 'Choose a payment method for this rule!';
$_['error_total']          = 'Totals must be numbers, and "at most" must not be lower than "at least"!';

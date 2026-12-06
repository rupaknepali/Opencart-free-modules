<?php
// Heading
$_['heading_title']     = 'Low Stock Alerts';

// Text
$_['text_extension']    = 'Extensions';
$_['text_success']      = 'Success: You have modified Low Stock Alerts!';
$_['text_edit']         = 'Settings';
$_['text_info']         = 'Get an email when an order takes a product or option down to the threshold, plus an optional daily report of everything that is running low. Only products with Subtract Stock set to Yes are checked.';
$_['text_mail_off']     = 'Store email is turned off, so no alerts can be sent. Choose a mail engine in <a href="%s" class="alert-link">System > Settings > Mail</a>.';
$_['text_cron']         = 'Daily report URL';
$_['text_cron_help']    = 'Open it once to test. To get the report every morning, add this line to your server\'s crontab (cPanel > Cron Jobs):';
$_['text_cron_save']    = 'Save the settings once to create the report URL.';
$_['text_open']         = 'Send now';
$_['text_low']          = 'Running low now';
$_['text_low_count']    = '%s item(s) at or below %s in stock';
$_['text_no_results']   = 'Nothing is at or below the threshold.';
$_['text_not_sent']     = 'Not yet';

// Column
$_['column_product']    = 'Product';
$_['column_option']     = 'Option';
$_['column_model']      = 'Model';
$_['column_quantity']   = 'In stock';
$_['column_alerted']    = 'Alert sent';
$_['column_action']     = 'Action';

// Entry
$_['entry_status']      = 'Status';
$_['entry_threshold']   = 'Alert at or below';
$_['entry_options']     = 'Check option quantities';
$_['entry_instant']     = 'Email after each order';
$_['entry_digest']      = 'Daily report';
$_['entry_email']       = 'Send alerts to';

// Help
$_['help_threshold']    = 'An item is low when its quantity is this number or less. 0 means out of stock only.';
$_['help_options']      = 'Also check option values (such as sizes and colors) that subtract stock.';
$_['help_instant']      = 'One email per order, listing only items that weren\'t reported yet. An item alerts again after it is restocked above the threshold.';
$_['help_digest']       = 'Lets the report URL below send a list of everything that is low.';
$_['help_email']        = 'Comma-separated. Leave empty to use the store email (%s).';

// Error
$_['error_permission']  = 'Warning: You do not have permission to modify Low Stock Alerts!';
$_['error_warning']     = 'Warning: Please check the form carefully for errors!';
$_['error_threshold']   = 'Enter a whole number, 0 or more!';
$_['error_email']       = '%s is not a valid email address!';

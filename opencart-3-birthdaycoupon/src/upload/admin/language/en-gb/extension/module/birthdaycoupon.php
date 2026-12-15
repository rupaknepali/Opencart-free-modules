<?php
// Heading
$_['heading_title']        = 'Birthday Coupons';

// Text
$_['text_extension']       = 'Extensions';
$_['text_enabled']         = 'Enabled';
$_['text_disabled']        = 'Disabled';
$_['text_success']         = 'Success: You have modified Birthday Coupons!';
$_['text_edit']            = 'Edit Birthday Coupons';
$_['text_info']            = 'Each customer with a birthday saved gets one unique, one-use coupon by email on their birthday, or a few days before. The code only works when that customer is logged in.';
$_['text_coupon']          = 'Coupon';
$_['text_who']             = 'Who gets one';
$_['text_sending']         = 'Sending';
$_['text_email']           = 'Email';
$_['text_percent']         = 'Percentage';
$_['text_amount']          = 'Fixed amount';
$_['text_no_field']        = 'There is no customer custom field of type Date yet. Add one in <a href="%s" target="_blank">Customers &gt; Custom Fields</a>: type Date, location Account, status Enabled, and tick the customer groups that should see it.';
$_['text_disabled_field']  = 'disabled';
$_['text_all_groups']      = 'Leave all unticked to include every customer group.';
$_['text_placeholders']    = 'Placeholders: {firstname} {lastname} {code} {discount} {expires} {store}. The message must contain {code}.';
$_['text_cron']            = 'Cron URL';
$_['text_cron_help']       = 'Call it once a day or once an hour, for example: <code style="word-break: break-all;">curl -s "%s"</code>. Running it again the same day sends nothing new.';
$_['text_last_run']        = 'Last run: %s';
$_['text_never']           = 'never';
$_['text_totals']          = '%d customers have a birthday saved; %d of them get coupons with the current filters.';
$_['text_upcoming']        = 'Birthdays in the next 30 days';
$_['text_no_upcoming']     = 'No birthdays in the next 30 days among the customers who get coupons.';
$_['text_today']           = 'today';
$_['text_in_days']         = 'in %d days';
$_['text_sent']            = 'Sent';
$_['text_failed']          = 'Failed';
$_['text_waiting']         = 'Not yet';
$_['text_used']            = 'Used';
$_['text_unused']          = 'Not used';
$_['text_log']             = 'Sent coupons';
$_['text_no_log']          = 'No coupons have been sent yet.';
$_['text_run']             = 'Run finished: %d sent, %d failed.';
$_['text_test']            = 'Send a test email';
$_['text_test_help']       = 'Uses the texts in the form, saved or not, with the sample code SAMPLE12. No coupon is created.';
$_['text_test_sent']       = 'Test email sent to %s.';
$_['text_deleted']         = 'Removed. The customer gets this year\'s coupon again on the next run, with a new code; the old code is switched off.';
$_['text_confirm_delete']  = 'Remove this row? The old code is switched off and a new coupon is sent on the next run if the birthday is still due.';

// Default email
$_['default_subject']      = 'Happy birthday, {firstname}! A gift from {store}';
$_['default_message']      = "Happy birthday, {firstname}!\n\nTo celebrate, here is {discount} off your next order at {store}. Log in to your account and enter this code at checkout:\n\n{code}\n\nThe code works once and is valid until {expires}.\n\nHave a wonderful day,\n{store}";
$_['default_button']       = 'Shop now';

// Column
$_['column_customer']      = 'Customer';
$_['column_birthday']      = 'Birthday';
$_['column_when']          = 'When';
$_['column_status']        = 'Coupon';
$_['column_date']          = 'Sent';
$_['column_code']          = 'Code';
$_['column_result']        = 'Email';
$_['column_action']        = '';

// Entry
$_['entry_status']         = 'Status';
$_['entry_field']          = 'Birthday field';
$_['entry_type']           = 'Discount type';
$_['entry_discount']       = 'Discount';
$_['entry_total']          = 'Minimum order';
$_['entry_shipping']       = 'Also free shipping';
$_['entry_days']           = 'Valid for (days)';
$_['entry_before']         = 'Send days before';
$_['entry_newsletter']     = 'Newsletter subscribers only';
$_['entry_customer_group'] = 'Customer groups';
$_['entry_prefix']         = 'Code prefix';
$_['entry_auto']           = 'Run on store visits';
$_['entry_subject']        = 'Subject';
$_['entry_message']        = 'Message';
$_['entry_button']         = 'Button text';
$_['entry_test_email']     = 'Send to';
$_['entry_test_language']  = 'Language';

// Help
$_['help_field']           = 'The customer custom field of type Date that holds the birthday. Customers fill it in on the register and account pages.';
$_['help_total']           = 'The cart subtotal needed before the coupon works. 0 for none.';
$_['help_days']            = 'Counted from the day the email goes out.';
$_['help_before']          = '0 sends on the birthday itself.';
$_['help_newsletter']      = 'Only customers who opted in to emails. Leave this on unless your privacy policy covers birthday emails.';
$_['help_prefix']          = 'Up to 12 letters, digits or dashes. Eight random characters follow it.';
$_['help_auto']            = 'Without a cron job, the first store visit of each hour runs the check.';
$_['help_button']          = 'Links to your store. Leave empty for no button.';

// Button
$_['button_run']           = 'Run now';
$_['button_test']          = 'Send test';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify Birthday Coupons!';
$_['error_warning']        = 'Warning: Please check the form carefully for errors!';
$_['error_field']          = 'Choose the custom field that holds the birthday.';
$_['error_discount']       = 'Enter a discount above 0 (at most 100 for a percentage).';
$_['error_total']          = 'The minimum order cannot be negative.';
$_['error_days']           = 'Enter 1 to 365 days.';
$_['error_before']         = 'Enter 0 to 60 days.';
$_['error_prefix']         = 'Use up to 12 letters, digits or dashes.';
$_['error_subject']        = 'Enter a subject of up to 200 characters.';
$_['error_message']        = 'The message must contain {code}.';
$_['error_email']          = 'Enter a valid email address.';
$_['error_disabled']       = 'Save the settings with Status on first.';

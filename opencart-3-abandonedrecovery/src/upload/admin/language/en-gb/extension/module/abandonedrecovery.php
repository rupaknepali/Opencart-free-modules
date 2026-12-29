<?php
// Heading
$_['heading_title']           = 'Abandoned Checkout Recovery';

// Text
$_['text_extension']          = 'Extensions';
$_['text_success']            = 'Success: You have modified Abandoned Checkout Recovery settings!';
$_['text_edit']               = 'Settings & Recovery Dashboard';
$_['text_enabled']            = 'Enabled';
$_['text_disabled']           = 'Disabled';
$_['text_pending']            = 'Pending';
$_['text_sent']               = 'Sent';
$_['text_recovered']          = 'Recovered';
$_['text_recovered_revenue']  = 'Recovered Revenue';
$_['text_no_results']         = 'No abandoned checkouts captured yet.';
$_['text_reminder_sent']      = 'Recovery email sent to %s.';
$_['text_cron_help']          = 'Schedule this URL every 15 minutes to send reminders automatically after the delay period.';

// Column
$_['column_email']            = 'Customer / Email';
$_['column_items']            = 'Cart Items';
$_['column_total']            = 'Total';
$_['column_coupon']           = 'Coupon';
$_['column_status']           = 'Status';
$_['column_reminders']        = 'Reminders';
$_['column_updated']          = 'Last Updated';
$_['column_action']           = 'Action';

// Entry
$_['entry_status']            = 'Status';
$_['entry_secret_key']        = 'HMAC Secret Key';
$_['entry_delay_minutes']     = 'Delay Before Reminder (Minutes)';
$_['entry_coupon_discount']   = 'Recovery Coupon Discount (%)';
$_['entry_coupon_days']       = 'Coupon Validity (Days)';
$_['entry_email_subject']     = 'Email Subject';
$_['entry_sort_order']        = 'Sort Order';
$_['entry_cron_url']          = 'Cron URL';

// Help
$_['help_secret_key']         = '48-character hex key used to sign one-click restore links and protect the cron endpoint.';
$_['help_coupon_discount']    = 'Set to 0 to send recovery links without generating a single-use coupon.';
$_['help_email_subject']      = 'Use {store} as a placeholder for your store name.';

// Button
$_['button_send_reminder']    = 'Send Reminder';

// Error
$_['error_permission']        = 'Warning: You do not have permission to modify Abandoned Checkout Recovery!';
$_['error_not_found']         = 'Abandoned checkout record not found.';
$_['error_already_recovered'] = 'This checkout has already been recovered.';
$_['error_mail_disabled']     = 'Mail engine is not configured or failed to send. Check System -> Settings -> Mail.';

<?php
// Heading
$_['heading_title']       = 'Replenishment Reminders';

// Text
$_['text_extension']      = 'Extensions';
$_['text_success']        = 'Success: Replenishment Reminders settings saved!';
$_['text_edit']           = 'Edit Replenishment Reminders';
$_['text_products']       = 'Reorder intervals';
$_['text_products_help']  = 'Add the products customers use up and buy again, with the number of days a typical order lasts. Only these products get reminders.';
$_['text_email']          = 'Email';
$_['text_placeholders']   = 'Placeholders: {firstname}, {product}, {days}, {store}. The email adds a reorder button and a "Stop reorder reminders" link.';
$_['text_due']            = 'Due now';
$_['text_due_help']       = 'What the next run sends. The daily cron job (Extensions > Cron Jobs) runs it, or use the button.';
$_['text_no_due']         = 'Nothing is due right now.';
$_['text_log']            = 'Last 20 reminders';
$_['text_no_log']         = 'No reminders sent yet.';
$_['text_stats']          = '%s reminders sent, %s reorder links clicked.';
$_['text_optouts']        = 'Unsubscribed emails';
$_['text_consent_news']   = 'Only customers subscribed to the newsletter';
$_['text_consent_all']    = 'Every customer and guest who ordered';
$_['text_run']            = 'Done: %s reminder(s) sent, %s failed.';
$_['text_status_sent']    = 'Sent';
$_['text_status_failed']  = 'Failed';
$_['text_clicked']        = 'Clicked';
$_['text_mail_off']       = 'Store email is turned off (System > Settings > Mail), so nothing can be sent yet.';

// Column
$_['column_product']      = 'Product';
$_['column_days']         = 'Remind after (days)';
$_['column_order']        = 'Order';
$_['column_email']        = 'Email';
$_['column_ordered']      = 'Ordered';
$_['column_status']       = 'Status';
$_['column_date']         = 'Date';

// Entry
$_['entry_status']        = 'Status';
$_['entry_product']       = 'Add product';
$_['entry_consent']       = 'Send to';
$_['entry_window']        = 'Catch-up window (days)';
$_['entry_limit']         = 'Emails per run';
$_['entry_subject']       = 'Subject';
$_['entry_body']          = 'Message';
$_['entry_button']        = 'Button text';

// Help
$_['help_consent']        = 'Reorder reminders are marketing email in many countries (GDPR, PECR, CAN-SPAM). Sending only to newsletter subscribers is the safe default.';
$_['help_window']         = 'How many days after the interval ends an order still gets a reminder. It stops a first run, or a long cron outage, from emailing years of old orders.';

// Button
$_['button_run']          = 'Send due reminders now';
$_['button_remove']       = 'Remove';

// Error
$_['error_permission']    = 'Warning: You do not have permission to modify Replenishment Reminders!';
$_['error_days']          = 'Enter a number of days from 1 to 365.';
$_['error_required']      = 'This field is required.';
$_['error_mail']          = 'Store email is turned off. Set it up in System > Settings > Mail first.';
$_['error_status']        = 'Turn the extension on and save before sending.';

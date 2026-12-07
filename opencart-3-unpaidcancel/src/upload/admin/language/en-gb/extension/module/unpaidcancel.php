<?php
// Heading
$_['heading_title']        = 'Auto-Cancel Unpaid Orders';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: You have modified Auto-Cancel Unpaid Orders!';
$_['text_edit']            = 'Edit Auto-Cancel Unpaid Orders';
$_['text_info']            = 'Orders paid by bank transfer, cheque or other offline methods often stay Pending forever. This extension emails the customer a payment reminder, then cancels the order if it is still unpaid. Cancelling goes through the normal order history, so stock is returned and the customer is notified.';
$_['text_run']             = 'Running the job';
$_['text_cron']            = 'Cron URL';
$_['text_cron_help']       = 'Best: call this URL every hour from your server\'s cron, e.g. 0 * * * * curl -s "URL" > /dev/null. Keep it secret.';
$_['text_last']            = 'Last run: %s';
$_['text_never']           = 'never';
$_['text_run_now']         = 'Run now';
$_['text_ran']             = 'Done: %s reminded, %s cancelled.';
$_['text_due']             = 'Due now';
$_['text_due_help']        = 'What the next run will do with the saved settings.';
$_['text_no_due']          = 'Nothing is due.';
$_['text_log']             = 'Recent actions';
$_['text_no_log']          = 'Nothing has been done yet.';
$_['text_age']             = '%sd %sh';
$_['text_action_reminder'] = 'Payment reminder';
$_['text_action_cancel']   = 'Cancel';
$_['text_remind_default']  = 'Hello {firstname}, we have not received your payment of {total} for order #{order_id} yet. Please pay within {days_left} days, or the order will be cancelled.';
$_['text_cancel_default']  = 'Order #{order_id} was cancelled because we did not receive payment within {days} days. If you still want the products, please place a new order.';

// Entry
$_['entry_status']         = 'Status';
$_['entry_methods']        = 'Payment methods';
$_['entry_statuses']       = 'Order statuses that mean unpaid';
$_['entry_remind']         = 'Send a reminder after (days)';
$_['entry_cancel']         = 'Cancel after (days)';
$_['entry_cancel_status']  = 'Cancelled order status';
$_['entry_notify']         = 'Email the customer when cancelling';
$_['entry_auto']           = 'Run on store visits';
$_['entry_remind_text']    = 'Reminder text';
$_['entry_cancel_text']    = 'Cancellation text';

// Help
$_['help_methods']         = 'Only orders paid with these methods are touched. Leave card and PayPal payments out: their unpaid orders usually stay in Missing Orders and are not affected anyway.';
$_['help_statuses']        = 'Usually Pending. Days count from when the order was placed.';
$_['help_remind']          = '0 = no reminder. The reminder is added to the order history and emailed to the customer once.';
$_['help_auto']            = 'Without a cron job, the job runs at most once an hour when someone visits the store.';
$_['help_text']            = 'Leave empty for the default text. {firstname}, {order_id}, {total}, {days} (cancel after) and {days_left} are replaced.';

// Column
$_['column_order']         = 'Order';
$_['column_customer']      = 'Customer';
$_['column_total']         = 'Total';
$_['column_payment']       = 'Payment';
$_['column_age']           = 'Age';
$_['column_action']        = 'Action';
$_['column_date']          = 'Date';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify Auto-Cancel Unpaid Orders!';
$_['error_cancel']         = 'Enter a number of days from 1 to 365.';
$_['error_remind']         = 'The reminder must come before the cancellation (or 0 for none).';
$_['error_methods']        = 'Choose at least one payment method.';
$_['error_statuses']       = 'Choose at least one order status.';
$_['error_cancel_status']  = 'The cancelled status can\'t be one of the unpaid statuses.';
$_['error_run']            = 'The run did not answer. Open the cron URL in a new tab to see why.';
$_['error_warning']        = 'Warning: Please check the form carefully for errors!';

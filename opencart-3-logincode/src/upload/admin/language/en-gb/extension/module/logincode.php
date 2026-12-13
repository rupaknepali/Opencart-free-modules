<?php
// Heading
$_['heading_title']      = 'Passwordless Login Code';

// Text
$_['text_extension']     = 'Extensions';
$_['text_enabled']       = 'Enabled';
$_['text_disabled']      = 'Disabled';
$_['text_success']       = 'Success: You have modified Passwordless Login Code!';
$_['text_edit']          = 'Edit Passwordless Login Code';
$_['text_info']          = 'Adds an "Email me a code" box under the password form on the login page. The customer types the one-time code from the email and is logged in. The password login keeps working.';
$_['text_limits']        = 'Limits';
$_['text_log']           = 'Recent code requests';
$_['text_no_log']        = 'No codes have been requested yet.';
$_['text_totals']        = 'Last 30 days: %d codes used to log in, %d sent but not used, %d for emails without an account, %d locked after wrong codes, %d emails that failed to send.';
$_['text_status_sent']   = 'Sent';
$_['text_status_used']   = 'Logged in';
$_['text_status_unknown']= 'No account';
$_['text_status_replaced']= 'Replaced';
$_['text_status_locked'] = 'Locked';
$_['text_status_failed'] = 'Mail failed';
$_['text_expired']       = 'Expired';
$_['text_security']      = 'How it stays safe: codes are stored only as a hash, work once, expire, stop after a few wrong tries, and only work in the browser that asked for them. The visitor sees the same answer whether or not an account exists.';

// Column
$_['column_date']        = 'Requested';
$_['column_email']       = 'Email';
$_['column_customer']    = 'Customer';
$_['column_ip']          = 'IP';
$_['column_attempts']    = 'Wrong tries';
$_['column_status']      = 'Result';

// Entry
$_['entry_status']       = 'Status';
$_['entry_length']       = 'Code length';
$_['entry_minutes']      = 'Code works for (minutes)';
$_['entry_attempts']     = 'Wrong tries per code';
$_['entry_email_limit']  = 'Codes per email in 15 minutes';
$_['entry_ip_limit']     = 'Codes per IP address in 1 hour';

// Help
$_['help_length']        = '4 to 8 digits.';
$_['help_attempts']      = 'After this many wrong codes the code stops working and the customer has to request a new one.';
$_['help_ip_limit']      = 'Counts all requests from one IP address, so one visitor cannot flood many inboxes.';

// Error
$_['error_permission']   = 'Warning: You do not have permission to modify Passwordless Login Code!';
$_['error_length']       = 'Enter 4 to 8.';
$_['error_minutes']      = 'Enter 1 to 60 minutes.';
$_['error_attempts']     = 'Enter 1 to 10.';
$_['error_email_limit']  = 'Enter 1 to 20.';
$_['error_ip_limit']     = 'Enter 1 to 500.';

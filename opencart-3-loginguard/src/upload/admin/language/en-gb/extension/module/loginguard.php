<?php
// Heading
$_['heading_title']          = 'Login Attempt Limiter';

// Text
$_['text_extension']         = 'Extensions';
$_['text_success']           = 'Success: You have modified Login Attempt Limiter!';
$_['text_edit']              = 'Edit Login Attempt Limiter';
$_['text_info']              = 'OpenCart 3 only counts failed logins per username or email address, so one IP can keep trying new names. This extension locks an IP address out of the admin login and the customer login after too many failed attempts, and emails you when it happens.';
$_['text_admin']             = 'Admin login';
$_['text_customer']          = 'Customer login';
$_['text_ip_remote']         = 'Direct connection (REMOTE_ADDR)';
$_['text_ip_cloudflare']     = 'Cloudflare (CF-Connecting-IP)';
$_['text_ip_forwarded']      = 'Your own proxy or load balancer (last X-Forwarded-For entry)';
$_['text_your_ip']           = 'With this setting your IP is <strong>%s</strong> (REMOTE_ADDR: %s). Add it to the whitelist if you share it with your team.';
$_['text_locks']             = 'Lockouts';
$_['text_rules']             = 'Lockout rules';
$_['text_attempts']          = 'Recent failed attempts';
$_['text_no_locks']          = 'No lockouts yet.';
$_['text_no_attempts']       = 'No failed attempts recorded.';
$_['text_active']            = 'Active';
$_['text_ended']             = 'Ended';
$_['text_unlock']            = 'Unlock';
$_['text_enabled_short']     = 'On';
$_['text_unlocked']          = 'Success: The IP address can log in again.';
$_['text_area_admin']        = 'Admin';
$_['text_area_customer']     = 'Customer';
$_['text_mail_subject']      = '[%s] %s locked for IP %s';
$_['text_mail_body']         = '<p>The Login Attempt Limiter locked an IP address out of your store.</p><table cellpadding="4"><tr><td><strong>Login</strong></td><td>%s</td></tr><tr><td><strong>IP address</strong></td><td>%s</td></tr><tr><td><strong>Last username or email tried</strong></td><td>%s</td></tr><tr><td><strong>Failed attempts</strong></td><td>%s</td></tr><tr><td><strong>Locked for</strong></td><td>%s minutes</td></tr><tr><td><strong>Browser</strong></td><td>%s</td></tr></table><p>If this was you or a colleague, lift the lock under Extensions &gt; Extensions &gt; Modules &gt; Login Attempt Limiter.</p>';

// Column
$_['column_area']            = 'Login';
$_['column_ip']              = 'IP address';
$_['column_username']        = 'Username / email';
$_['column_attempts']        = 'Attempts';
$_['column_until']           = 'Locked until';
$_['column_date']            = 'Date';
$_['column_action']          = 'Action';

// Entry
$_['entry_status']           = 'Status';
$_['entry_ip_source']        = 'Read the IP address from';
$_['entry_admin_status']     = 'Protect the admin login';
$_['entry_admin_attempts']   = 'Admin: failed attempts allowed';
$_['entry_customer_status']  = 'Protect the customer login';
$_['entry_customer_attempts']= 'Customer: failed attempts allowed';
$_['entry_window']           = 'Counted within (minutes)';
$_['entry_lockout']          = 'Lock out for (minutes)';
$_['entry_whitelist']        = 'Never lock these IPs';
$_['entry_alert']            = 'Email me about lockouts';
$_['entry_alert_email']      = 'Alert email';

// Help
$_['help_ip_source']         = 'Only choose a header that your own proxy or Cloudflare sets. Anyone can send X-Forwarded-For, so trusting it without a proxy lets an attacker pretend to be a new IP on every try.';
$_['help_customer']          = 'OpenCart\'s own Max Login Attempts setting (Settings > Option) still limits each email address. This limit is per IP, across all email addresses.';
$_['help_whitelist']         = 'One IP or IPv4 range per line, for example 203.0.113.7 or 203.0.113.0/24.';
$_['help_alert_email']       = 'Leave empty to use the store email address. Store mail must be set up in Settings > Mail.';

// Error
$_['error_permission']       = 'Warning: You do not have permission to modify Login Attempt Limiter!';
$_['error_range']            = 'Enter a number from %s to %s.';
$_['error_whitelist']        = '"%s" is not an IP address or range.';
$_['error_email']            = 'Enter a valid email address.';
$_['error_warning']          = 'Warning: Please check the form carefully for errors!';
$_['error_locked']           = 'Too many failed login attempts from your network. Please try again in %s minutes.';

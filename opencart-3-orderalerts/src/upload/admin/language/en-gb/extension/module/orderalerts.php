<?php
// Heading
$_['heading_title']          = 'Telegram & Slack Order Alerts';

// Text
$_['text_extension']         = 'Extensions';
$_['text_success']           = 'Success: You have modified Telegram & Slack Order Alerts!';
$_['text_edit']              = 'Edit Telegram & Slack Order Alerts';
$_['text_info']              = 'Get a message in a Telegram chat or a Slack channel for every new order and for the order statuses you pick. Customer details are sent to Telegram or Slack, so only include what your team needs.';
$_['text_telegram']          = 'Telegram';
$_['text_slack']             = 'Slack';
$_['text_messages']          = 'What to send';
$_['text_telegram_help']     = 'Create a bot with @BotFather (/newbot) to get the token. Add the bot to your group or send it a message, then open https://api.telegram.org/bot&lt;token&gt;/getUpdates and copy chat.id. Group IDs start with a minus sign.';
$_['text_slack_help']        = 'In Slack, create an app, turn on Incoming Webhooks, click Add New Webhook and pick a channel. Treat the webhook URL like a password: anyone who has it can post to the channel.';
$_['text_log']               = 'Recent messages';
$_['text_no_log']            = 'No messages sent yet.';
$_['text_channel_telegram']  = 'Telegram';
$_['text_channel_slack']     = 'Slack';
$_['text_event_new']         = 'New order';
$_['text_event_status']      = 'Status change';
$_['text_event_test']        = 'Test';
$_['text_sent']              = 'Sent';
$_['text_failed']            = 'Failed';
$_['text_test_title']        = '✅ Test message from %s';
$_['text_test_label']        = 'Result';
$_['text_test_value']        = 'Order alerts can reach this chat.';
$_['text_test_link']         = 'Open the admin';
$_['text_test_ok']           = '%s: sent (%s)';
$_['text_test_fail']         = '%s: failed (%s)';

// Column
$_['column_date']            = 'Date';
$_['column_order']           = 'Order';
$_['column_channel']         = 'Channel';
$_['column_event']           = 'Event';
$_['column_result']          = 'Result';
$_['column_response']        = 'Response';

// Entry
$_['entry_status']           = 'Status';
$_['entry_telegram_status']  = 'Send to Telegram';
$_['entry_telegram_token']   = 'Bot token';
$_['entry_telegram_chat_id'] = 'Chat ID';
$_['entry_telegram_api']     = 'Bot API server';
$_['entry_slack_status']     = 'Send to Slack';
$_['entry_slack_webhook']    = 'Webhook URL';
$_['entry_notify_new']       = 'New orders';
$_['entry_notify_status']    = 'Status changes to';
$_['entry_products']         = 'List products';
$_['entry_contact']          = 'Include email and phone';
$_['entry_low_stock']        = 'Low stock warning at';

// Help
$_['help_telegram_api']      = 'Leave as https://api.telegram.org unless you run your own Bot API server.';
$_['help_notify_status']     = 'Send a message when an order moves to one of these statuses, for example Shipped or Refunded.';
$_['help_low_stock']         = 'Add a warning to new order messages when a product\'s stock is at or below this number. 0 turns it off.';

// Button
$_['button_test']            = 'Send test message';

// Error
$_['error_warning']          = 'Warning: Please check the form carefully for errors!';
$_['error_permission']       = 'Warning: You do not have permission to modify Telegram & Slack Order Alerts!';
$_['error_telegram_token']   = 'The bot token looks like 123456789:AAE... (digits, a colon, then letters).';
$_['error_telegram_chat_id'] = 'Enter a numeric chat ID, such as -1001234567890, or a public @channelname.';
$_['error_url']              = 'Enter a full URL starting with https://.';
$_['error_slack_webhook']    = 'Enter the full webhook URL, such as https://hooks.slack.com/services/...';
$_['error_low_stock']        = 'Enter a number from 0 to 100000.';
$_['error_no_channel']       = 'Switch on Telegram or Slack first.';

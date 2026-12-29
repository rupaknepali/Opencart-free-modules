<?php
// Heading
$_['heading_title']             = 'Webocreation Passkeys (WebAuthn)';

// Text
$_['text_extension']            = 'Extensions';
$_['text_success']              = 'Success: You have modified Webocreation Passkeys settings!';
$_['text_edit']                 = 'Edit Webocreation Passkeys';
$_['text_revoked']              = 'Success: Passkey credential has been revoked.';
$_['text_credentials']          = 'Registered Customer Passkeys';
$_['text_no_credentials']       = 'No passkeys have been registered yet.';
$_['text_uv_preferred']         = 'Preferred (biometrics/PIN when available)';
$_['text_uv_required']          = 'Required (always require biometrics/PIN)';
$_['text_uv_discouraged']       = 'Discouraged (presence check only)';
$_['text_confirm_revoke']       = 'Are you sure you want to revoke this passkey?';

// Entry
$_['entry_status']              = 'Status';
$_['entry_rp_name']             = 'Relying Party Name';
$_['entry_rp_id']               = 'Relying Party ID (Domain)';
$_['entry_admin_login']         = 'Admin Passkey Support';
$_['entry_customer_login']      = 'Customer Passkey Login';
$_['entry_user_verification']   = 'User Verification';

// Help
$_['help_rp_name']              = 'Human-readable store name shown in the browser passkey prompt.';
$_['help_rp_id']                = 'Optional domain (e.g. example.com). Leave blank to auto-detect from HTTP_HOST.';
$_['help_user_verification']    = 'Controls whether the authenticator must verify the user (Face ID, Touch ID, Windows Hello, PIN).';

// Column
$_['column_customer']           = 'Customer';
$_['column_label']              = 'Passkey Label';
$_['column_sign_count']         = 'Sign Count';
$_['column_last_used']          = 'Last Used';
$_['column_date_added']         = 'Date Added';
$_['column_action']             = 'Action';

// Button
$_['button_revoke']             = 'Revoke';

// Error
$_['error_permission']          = 'Warning: You do not have permission to modify Webocreation Passkeys!';
$_['error_rp_name']             = 'Relying Party Name must be between 1 and 128 characters!';
$_['error_not_found']           = 'Warning: Passkey credential not found!';

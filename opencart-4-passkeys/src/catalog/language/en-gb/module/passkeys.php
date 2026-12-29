<?php
// Heading
$_['heading_passkeys']          = 'Passkeys (Passwordless Login)';

// Text
$_['text_sign_in_passkey']      = 'Sign in with Passkey';
$_['text_or_passkey']           = 'Or sign in without a password';
$_['text_manage_passkeys']      = 'Manage your passkeys for faster, phishing-resistant sign-in using Face ID, Touch ID, Windows Hello, or a security key.';
$_['text_add_passkey']          = 'Add a Passkey';
$_['text_passkey_label']        = 'Passkey Name (e.g. MacBook Touch ID)';
$_['text_default_label']        = 'My Passkey';
$_['text_no_passkeys']          = 'You have not registered any passkeys yet.';
$_['text_last_used']            = 'Last used:';
$_['text_never']                = 'Never';
$_['text_added']                = 'Added:';
$_['text_remove']               = 'Remove';
$_['text_register_success']     = 'Passkey registered successfully!';
$_['text_delete_success']       = 'Passkey removed.';
$_['text_confirm_delete']       = 'Are you sure you want to remove this passkey?';
$_['text_not_supported']        = 'Passkeys (WebAuthn) are not supported by this browser or require HTTPS.';
$_['text_authenticating']       = 'Waiting for passkey...';
$_['text_registering']          = 'Creating passkey...';

// Error
$_['error_disabled']            = 'Passkey authentication is currently disabled.';
$_['error_login_required']      = 'Please log in to manage passkeys.';
$_['error_invalid_request']     = 'Invalid passkey request payload.';
$_['error_challenge_expired']   = 'Passkey challenge expired or missing. Please try again.';
$_['error_origin_mismatch']     = 'Origin verification failed.';
$_['error_rp_mismatch']         = 'Relying Party ID hash verification failed.';
$_['error_user_presence']       = 'User presence flag was not set by the authenticator.';
$_['error_user_verification']   = 'User verification is required but was not performed.';
$_['error_credential_unknown']  = 'Passkey credential not recognized.';
$_['error_signature_invalid']   = 'Passkey signature verification failed.';
$_['error_sign_count']          = 'Passkey sign counter anomaly detected (possible cloned authenticator).';
$_['error_unsupported_key']     = 'Unsupported public key algorithm. Only ES256 (P-256) and RS256 (RSA) are supported.';
$_['error_customer_not_found']  = 'Customer account not found or disabled.';

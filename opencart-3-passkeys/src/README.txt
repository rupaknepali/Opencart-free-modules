Webocreation Passkeys — WebAuthn Passwordless Login (OpenCart 3.0.5.1)
=========================================================================

Passwordless WebAuthn / FIDO2 Passkey authentication for OpenCart 3.
Zero core file edits. Pure PHP WebAuthn verification (no Composer required).

Features:
- Customer Passkey registration & management in My Account
- "Sign in with Passkey" button on Account Login (supports discoverable passkeys and email-scoped passkeys)
- Pure PHP CBOR decoder and COSE (ES256 P-256 & RS256 RSA) to PEM SPKI converter
- OpenSSL signature verification with sign_count replay protection
- Admin panel to configure Relying Party (RP Name, RP ID, User Verification) and view/revoke customer passkeys

Installation (OpenCart 3.0.5.1):
1. Upload passkeys.ocmod.zip via Extensions -> Installer (or copy upload/* to your OpenCart root).
2. Go to Extensions -> Extensions -> Modules -> Webocreation Passkeys and click Install.
3. Click Edit, configure settings, set Status to Enabled, and Save.

Requirements:
- PHP 7.4+ with OpenSSL extension enabled
- HTTPS (or http://localhost for local development)

Support & Documentation:
https://webocreation.com/opencart-4-and-3-webauthn-passkeys-passwordless-login/

Webocreation Passkeys — WebAuthn Passwordless Login (OpenCart 4.1.0.4)
=========================================================================

Passwordless WebAuthn / FIDO2 Passkey authentication for OpenCart 4.
Zero core file edits. Pure PHP WebAuthn verification (no Composer required).

Features:
- Customer Passkey registration & management in My Account
- "Sign in with Passkey" button on Account Login (supports discoverable passkeys and email-scoped passkeys)
- Pure PHP CBOR decoder and COSE (ES256 P-256 & RS256 RSA) to PEM SPKI converter
- OpenSSL signature verification with sign_count replay protection
- Admin panel to configure Relying Party (RP Name, RP ID, User Verification) and view/revoke customer passkeys

Installation (OpenCart 4.1.0.4):
1. Upload passkeys.ocmod.zip via Extensions -> Installer.
2. Click Install on "Webocreation Passkeys — WebAuthn Passwordless Login".
3. Go to Extensions -> Extensions -> Modules -> Webocreation Passkeys and click Install.
4. Edit the module settings, enable Status, and Save.

Requirements:
- PHP 8.1+ with OpenSSL extension enabled
- HTTPS (or http://localhost for local development)

Support & Documentation:
https://webocreation.com/opencart-4-and-3-webauthn-passkeys-passwordless-login/

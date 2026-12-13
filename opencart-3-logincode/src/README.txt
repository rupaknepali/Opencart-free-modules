Passwordless Login Code for OpenCart 3.0.5.1
https://webocreation.com/opencart-passwordless-login-code/

1. Extensions > Installer: upload logincode.ocmod.zip.
2. Extensions > Extensions > Modules: install Passwordless Login Code, then edit it.
3. Set Status to Enabled and save. Mail must work (System > Settings > Mail).

No core files are changed and there is no OCMOD XML. One event is added: catalog/view/account/login/after.
The storefront box template is in catalog/view/theme/default/template/extension/module/logincode.twig.

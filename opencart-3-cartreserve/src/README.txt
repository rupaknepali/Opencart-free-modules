Cart Stock Reservation for OpenCart 3.0.5.1
https://webocreation.com/opencart-cart-stock-reservation/

1. Extensions > Installer: upload cartreserve.ocmod.zip.
2. Extensions > Extensions > Modules: install Cart Stock Reservation, then edit it.
3. Set the hold time and the stock threshold, set Status to Enabled and save.

No core files are changed and there is no OCMOD XML. Ten events are added (cart add/edit/remove, cart page,
checkout confirm, payment confirm, checkout success and the product page).
The cart notice template is in catalog/view/theme/default/template/extension/module/cartreserve.twig.

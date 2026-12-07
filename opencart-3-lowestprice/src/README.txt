Lowest Price in the Last 30 Days (EU Omnibus) for OpenCart 3.0.x
=============================================================
Guide: https://webocreation.com/opencart-lowest-price-30-days-omnibus/

When a product is on special, the product page (and optionally category, search and other product lists)
shows "Lowest price in the 30 days before the discount: $X", as the EU Price Indication Directive
(Article 6a, added by the Omnibus Directive) requires for price reductions.

Install
1. Extensions > Installer: upload lowestprice.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Lowest Price in the Last 30 Days", then edit it.
3. Set Status to Enabled and Save.

How it works
- A table (oc_lowestprice_history) keeps each product's lowest price per day and customer group.
- Prices are recorded on install, once a day on the first store front visit, and when a product is saved.
- The note uses the lowest recorded price in the 30 days before the current special started.
- Until there is history from before a special, it shows the regular price (or nothing; see the settings).

No core files are changed (five events, no OCMOD modification). Uninstalling removes the events and the price history table.
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.

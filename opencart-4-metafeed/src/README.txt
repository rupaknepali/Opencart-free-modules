Meta Catalog Feed for OpenCart 4.1.0.4
======================================

A CSV product feed for a Facebook and Instagram catalog (Meta Commerce Manager).

Install
1. Extensions > Installer > Upload metafeed.ocmod.zip, then click Install (green +).
2. Extensions > Extensions > choose Modules > Meta Catalog Feed > Install, then Edit.
3. Pick the currency, switch Status on and Save. Copy the feed URL.
4. In Meta Commerce Manager, add a data feed to your catalog with a scheduled URL and paste the feed URL.

Columns
id, title, description, availability, condition, price, sale_price, link, image_link, additional_image_link,
brand, gtin, mpn, product_type, google_product_category, quantity_to_sell_on_facebook

Notes
- Prices come from OpenCart: the product price, quantity-1 discounts and specials for the default customer
  group. Extensions that change prices only on the page are not included.
- Products without a main image or with price 0 are left out. The settings page lists them.
- Options are not exported as variants.

More: https://webocreation.com/opencart-meta-catalog-feed/

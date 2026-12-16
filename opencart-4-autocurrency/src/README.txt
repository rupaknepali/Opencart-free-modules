Auto Currency by Country for OpenCart 4.1.0.4
=============================================

On a visitor's first page view, switches the store to the currency of their country.

Install
1. Extensions > Installer > Upload autocurrency.ocmod.zip, then click Install (green +).
2. Extensions > Extensions > choose Modules > Auto Currency by Country > Install, then Edit.
3. Enable the currencies you want in System > Localisation > Currencies, switch Status on and Save.

Where the country comes from
- A country header: CF-IPCountry from Cloudflare (turn on IP Geolocation), CloudFront-Viewer-Country from
  Amazon CloudFront, or one your own server adds from a GeoIP database.
- Fallback: the region in the browser language (Accept-Language), such as en-GB.

How it works
- A startup action that runs after OpenCart picks the default currency. It only acts when the visitor has no
  currency cookie yet, so a currency picked in the switcher is never overridden.
- Crawlers (Googlebot and others) keep the default currency.
- No core files are changed.

Full-page caches: if a cache serves the same HTML to everyone, the first visitor's currency can be cached.
Exclude visitors without a currency cookie from the cache, or turn the cache off for them.

More: https://webocreation.com/opencart-auto-currency-by-country/

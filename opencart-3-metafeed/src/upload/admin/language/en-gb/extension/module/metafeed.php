<?php
// Heading
$_['heading_title']        = 'Meta Catalog Feed';

// Text
$_['text_extension']       = 'Extensions';
$_['text_success']         = 'Success: You have modified Meta Catalog Feed!';
$_['text_edit']            = 'Edit Meta Catalog Feed';
$_['text_info']            = 'A CSV product feed for a Facebook and Instagram catalog. Add the feed URL as a scheduled data feed in Meta Commerce Manager, and Meta fetches it on the schedule you choose, at most once an hour.';
$_['text_feed']            = 'Feed URL';
$_['text_feed_help']       = 'Save first, then paste this URL into Commerce Manager. Anyone with the URL can read your product list, which is public on your store anyway.';
$_['text_open']            = 'Open feed';
$_['text_check']           = 'Product check';
$_['text_summary']         = '%s of %s enabled products go into the feed. %s of them have a GTIN (EAN, UPC, JAN or ISBN).';
$_['text_skip_image']      = 'Left out: no main image';
$_['text_skip_price']      = 'Left out: price is 0';
$_['text_skip_stock']      = 'Left out: out of stock';
$_['text_small']           = 'Included, but the main image is smaller than 500 x 500 pixels';
$_['text_all_good']        = 'Every enabled product is in the feed.';

// Entry
$_['entry_status']         = 'Status';
$_['entry_key']            = 'Feed key';
$_['entry_currency']       = 'Currency';
$_['entry_tax']            = 'Prices include tax';
$_['entry_out_of_stock']   = 'Include out of stock products';
$_['entry_condition']      = 'Condition';
$_['entry_brand']          = 'Brand when none is set';
$_['entry_category']       = 'Google product category';
$_['entry_cache']          = 'Cache (minutes)';

// Help
$_['help_key']             = 'Letters and digits, 16 to 64 characters. Change it to stop an old URL from working.';
$_['help_currency']        = 'Meta allows one currency per feed. Prices are converted with your currency rates.';
$_['help_tax']             = 'Usually on in the EU, UK and Australia, where shown prices include VAT, and off in the US.';
$_['help_out_of_stock']    = 'Meta shows them as "out of stock". Turn off to leave them out.';
$_['help_brand']           = 'Products without a manufacturer get this brand. Empty uses your store name.';
$_['help_category']        = 'Optional, for every product: a Google category name or ID, such as 267 or Electronics > Communications > Telephony > Mobile Phones.';
$_['help_cache']           = 'Keep a built copy for this long. 0 builds the feed on every request.';

// Error
$_['error_warning']        = 'Warning: Please check the form carefully for errors!';
$_['error_permission']     = 'Warning: You do not have permission to modify Meta Catalog Feed!';
$_['error_key']            = 'Use 16 to 64 letters and digits.';
$_['error_cache']          = 'Enter a number from 0 to 1440.';

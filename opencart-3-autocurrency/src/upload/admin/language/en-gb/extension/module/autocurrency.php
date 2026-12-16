<?php
// Heading
$_['heading_title']            = 'Auto Currency by Country';

// Text
$_['text_extension']           = 'Extensions';
$_['text_success']             = 'Success: You have modified Auto Currency by Country!';
$_['text_edit']                = 'Edit Auto Currency by Country';
$_['text_info']                = 'On a visitor\'s first page view, the store switches to the currency of their country. Anyone who picks a currency in the switcher keeps it, and search engine crawlers always see your default currency.';
$_['text_preview']             = 'Your browser right now';
$_['text_country']             = 'Country';
$_['text_source']              = 'Found from';
$_['text_currency']            = 'Currency';
$_['text_source_header']       = 'Country header';
$_['text_source_accept_language'] = 'Browser language (Accept-Language)';
$_['text_unknown']             = 'Unknown';
$_['text_no_match']            = '(no match, so the fallback or default is kept)';
$_['text_map']                 = 'Built-in country list';
$_['text_map_help']            = 'Only currencies enabled in System > Localisation > Currencies are used. Greyed rows are not enabled in your store.';
$_['text_default']             = '--- Store default (%s) ---';

// Column
$_['column_currency']          = 'Currency';
$_['column_countries']         = 'Countries';

// Entry
$_['entry_status']             = 'Status';
$_['entry_header']             = 'Country header';
$_['entry_accept_language']    = 'Use browser language as a fallback';
$_['entry_skip_bots']          = 'Default currency for crawlers';
$_['entry_fallback']           = 'Everyone else';
$_['entry_rules']              = 'Custom rules';

// Help
$_['help_header']              = 'CF-IPCountry is added by Cloudflare when IP Geolocation is on (Network settings). Use CloudFront-Viewer-Country on Amazon CloudFront, or the header your own server sets. Leave empty to skip.';
$_['help_accept_language']     = 'If there is no country header, use the region in the browser language, such as en-GB for the United Kingdom. It describes the browser, not where the visitor is.';
$_['help_skip_bots']           = 'Googlebot crawls mostly from the US. Keep it on so search engines index your default prices.';
$_['help_fallback']            = 'Currency for visitors whose country has no enabled currency.';
$_['help_rules']               = 'One rule per line, overriding the built-in list. Examples: CH=EUR or NO,SE,DK=EUR.';

// Error
$_['error_warning']            = 'Warning: Please check the form carefully for errors!';
$_['error_permission']         = 'Warning: You do not have permission to modify Auto Currency by Country!';
$_['error_header']             = 'Use letters, digits and dashes only, such as CF-IPCountry.';
$_['error_rules']              = 'This line is not a rule: %s. Use two-letter country codes, an equals sign and a currency code, such as CH=EUR.';

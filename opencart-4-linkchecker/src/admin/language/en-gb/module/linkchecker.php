<?php
// Heading
$_['heading_title']        = 'Broken Link Checker';

// Text
$_['text_extension']       = 'Extensions';
$_['text_menu']            = 'Broken Links';
$_['text_success']         = 'Success: Broken Link Checker settings saved!';
$_['text_info']            = 'Checks every link, image and embedded video in your products, categories, information pages, articles, reviews, comments, banners and HTML modules. Links are checked a few at a time, in the background, so the store stays fast.';
$_['text_links']           = 'Links';
$_['text_settings']        = 'Settings';
$_['text_scanning']        = 'Running…';
$_['text_progress']        = 'Items read: %s. Links checked: %s. Waiting: %s.';
$_['text_progress_scan']   = 'Reading your content for links…';
$_['text_idle']            = 'Up to date. Last run: %s.';
$_['text_never']           = 'Not run yet. Click Scan now, or keep any admin page open.';
$_['text_busy']            = 'Another check is running (a cron job or another admin tab). Waiting for it…';
$_['text_due']             = 'Links due for a check: %s.';
$_['text_dashboard']       = '<strong>Broken Link Checker:</strong> broken links in your store: %s.';
$_['text_not_checked']     = 'Not checked yet';
$_['text_pagination']      = 'Showing %d to %d of %d (%d Pages)';
$_['text_all']             = 'All';
$_['text_none']            = 'Nothing here.';
$_['text_none_broken']     = 'No broken links. 🎉';
$_['text_bulk']            = 'Bulk actions';
$_['text_found_in']        = 'Found in';
$_['text_more_places']     = '+%s more';
$_['text_redirects_to']    = 'Redirects to';
$_['text_since']           = 'failing since %s';
$_['text_failures']        = '%s failed checks';
$_['text_marked_ok']       = 'Marked as not broken';
$_['text_internal']        = 'Internal links';
$_['text_external']        = 'External links';
$_['text_places']          = 'Where this link appears';
$_['text_log']             = 'Last checks';
$_['text_raw']             = 'As written';
$_['text_next']            = 'Next check';
$_['text_response']        = 'Response time';
$_['text_suggest_none']    = 'The Wayback Machine has no copy of this page.';
$_['text_suggest_timeout'] = 'The Wayback Machine didn\'t answer in time. Try again in a moment.';
$_['text_suggest_found']   = 'Archived copy from %s:';
$_['text_use']             = 'Use it';
$_['text_confirm_unlink']  = 'Remove this link from every place it appears? The link text stays; images and embeds are removed.';
$_['text_confirm_bulk']    = 'Apply this action to the selected links?';
$_['text_cron_help']       = 'For checks without anyone in the admin, call this URL every hour from your hosting\'s cron (for example <code>wget -qO- "URL" &gt;/dev/null</code>), or switch on the <strong>linkchecker</strong> job in <a href="%s">Extensions &gt; Cron Jobs</a> if your server runs OpenCart\'s cron.php.';
$_['text_mail_off']        = 'Your store has no mail engine set (System &gt; Settings &gt; Mail), so emails can\'t be sent yet.';
$_['text_section_scan']    = 'What to check';
$_['text_section_check']   = 'How links are checked';
$_['text_section_notify']  = 'Notifications';
$_['text_section_front']   = 'Broken links on the storefront';
$_['text_section_run']     = 'Running the checks';

$_['text_done_recheck']    = 'Rechecked: %s.';
$_['text_done_dismiss']    = 'Dismissed: %s. Dismissed links are still checked, but hidden from the lists.';
$_['text_done_undismiss']  = 'Back in the lists: %s.';
$_['text_done_notbroken']  = 'Marked as not broken: %s.';
$_['text_done_unlink']     = 'Link removed. Places changed: %s.';
$_['text_done_fix']        = 'Redirect fixed: the link now points straight at the final URL. Places changed: %s.';
$_['text_done_edit']       = 'URL changed. Places changed: %s. The new URL is checked on the next run.';

// Status
$_['status_broken']        = 'Broken';
$_['status_warning']       = 'Warning';
$_['status_redirect']      = 'Redirect';
$_['status_ok']            = 'OK';
$_['status_pending']       = 'Not checked yet';
$_['status_dismissed']     = 'Dismissed';
$_['status_all']           = 'All links';

// Groups ("Look for links in")
$_['group_product']        = 'Products';
$_['group_category']       = 'Categories';
$_['group_information']    = 'Information pages';
$_['group_article']        = 'Articles (CMS)';
$_['group_topic']          = 'Topics (CMS)';
$_['group_review']         = 'Product reviews';
$_['group_comment']        = 'Article comments';
$_['group_banner']         = 'Banners';
$_['group_manufacturer']   = 'Brands';
$_['group_module']         = 'HTML modules';

// Link types
$_['type_link']            = 'Links';
$_['type_image']           = 'Images';
$_['type_embed']           = 'Embeds (iframe, video, audio)';
$_['type_text']            = 'Plain-text URLs in descriptions';

// Columns
$_['column_url']           = 'URL';
$_['column_status']        = 'Status';
$_['column_text']          = 'Link text';
$_['column_source']        = 'Source';
$_['column_checked']       = 'Last checked';
$_['column_date']          = 'Date';
$_['column_code']          = 'Code';
$_['column_message']       = 'Result';
$_['column_type']          = 'Type';
$_['column_language']      = 'Language';

// Entry
$_['entry_search']         = 'Search URL, link text or source';
$_['entry_group']          = 'Found in';
$_['entry_type']           = 'Type';
$_['entry_scope']          = 'Internal / external';
$_['entry_status']         = 'Status';
$_['entry_sources']        = 'Look for links in';
$_['entry_types']          = 'Link types';
$_['entry_internal']       = 'Check internal links';
$_['entry_external']       = 'Check external links';
$_['entry_enabled_only']   = 'Only enabled items';
$_['entry_exclude']        = 'Exclusion list';
$_['entry_interval']       = 'Check each link every';
$_['entry_retry']          = 'Retry failing links after';
$_['entry_threshold']      = 'Broken after';
$_['entry_warnings']       = 'Report temporary problems as warnings';
$_['entry_timeout']        = 'Timeout';
$_['entry_budget']         = 'Work at most';
$_['entry_delay']          = 'Wait between requests to the same site';
$_['entry_user_agent']     = 'User agent';
$_['entry_internal_base']  = 'Fetch internal links through';
$_['entry_youtube']        = 'Check YouTube videos';
$_['entry_background']     = 'Check while the admin is open';
$_['entry_cron_url']       = 'Cron URL';
$_['entry_notify']         = 'Email new broken links';
$_['entry_email']          = 'Send to';
$_['entry_dashboard']      = 'Dashboard notice';
$_['entry_front_style']    = 'Style broken links';
$_['entry_front_nofollow'] = 'Add rel="nofollow"';
$_['entry_front_remove']   = 'Remove broken links';
$_['entry_front_admin']    = 'Only for logged-in admins';
$_['entry_css']            = 'CSS';
$_['entry_suggestions']    = 'Wayback Machine suggestions';
$_['entry_new_key']        = 'Make a new key';
$_['entry_url']            = 'New URL';

// Help
$_['help_status']          = 'Turns on the scans, the background checks, the cron job, the storefront styling and the notices.';
$_['help_enabled_only']    = 'Skip disabled products, categories, pages, articles and unapproved reviews and comments.';
$_['help_exclude']         = 'One per line. Links whose URL contains any of these are not checked, e.g. <code>example.com</code> or <code>*/affiliate/*</code>.';
$_['help_interval']        = 'Hours. Working links are checked again after this long.';
$_['help_retry']           = 'Hours. Links with a warning are checked again sooner.';
$_['help_threshold']       = 'Failed checks in a row before a timeout or server error counts as broken. 404 and 410 are broken at once.';
$_['help_warnings']        = 'Off: timeouts, server errors and blocked requests (403, 429) are reported as broken straight away.';
$_['help_timeout']         = 'Seconds to wait for a site to answer.';
$_['help_budget']          = 'Seconds per run. Each run reads part of your content and checks the links that are due, then stops.';
$_['help_delay']           = 'Milliseconds. Rate limit, so no site sees a burst of requests from your store.';
$_['help_internal_base']   = 'Leave empty. Only for servers that can\'t open their own public address (Docker, some proxies): e.g. <code>http://127.0.0.1</code>. Store images and files are always checked on disk.';
$_['help_youtube']         = 'YouTube shows a page for removed videos too, so videos are checked with YouTube\'s oEmbed endpoint.';
$_['help_background']      = 'While any admin page is open, a short run starts every few minutes (at most one at a time).';
$_['help_notify']          = 'One email per run that finds new broken links, listing them.';
$_['help_email']           = 'Leave empty for the store email (%s).';
$_['help_dashboard']       = 'A notice on the admin dashboard and a counter next to Catalog &gt; Broken Links.';
$_['help_front_style']     = 'Adds the class <code>blc-broken</code> to broken links in descriptions, so the CSS below can strike them through.';
$_['help_front_nofollow']  = 'Tells search engines not to follow broken links.';
$_['help_front_remove']    = 'Shows the link text without the link (class <code>blc-removed</code>). Nothing changes in the database.';
$_['help_front_admin']     = 'Preview: only you see the styling while logged in to the admin.';
$_['help_suggestions']     = 'Offers an archived copy from the Internet Archive when you edit a broken URL.';
$_['help_types']           = 'Plain-text URLs in reviews and comments are always checked when Links is on.';
$_['help_user_agent']      = 'Some sites refuse requests that don\'t look like a browser.';

// Button
$_['button_scan']          = 'Scan now';
$_['button_rescan']        = 'Rescan everything';
$_['button_export']        = 'Export CSV';
$_['button_view']          = 'View broken links';
$_['button_apply']         = 'Apply';
$_['button_edit_url']      = 'Edit URL';
$_['button_unlink']        = 'Unlink';
$_['button_notbroken']     = 'Not broken';
$_['button_dismiss']       = 'Dismiss';
$_['button_undismiss']     = 'Undismiss';
$_['button_recheck']       = 'Recheck';
$_['button_fix']           = 'Fix redirect';
$_['button_details']       = 'Details';
$_['button_suggest']       = 'Suggestions';
$_['button_update']        = 'Update';
$_['button_cancel']        = 'Cancel';
$_['button_edit_source']   = 'Edit';
$_['button_view_page']     = 'View page';
$_['button_copy']          = 'Copy';

// Error
$_['error_permission']     = 'Warning: You do not have permission to modify the Broken Link Checker!';
$_['error_selection']      = 'Select at least one link.';
$_['error_action']         = 'Unknown action.';
$_['error_url']            = 'Enter a URL without spaces, quotes or angle brackets.';
$_['error_email']          = 'Enter a valid email address.';
$_['error_internal_base']  = 'Enter only a scheme, host and optional port, e.g. http://127.0.0.1:8080';
$_['error_css']            = 'CSS can\'t contain HTML tags.';
$_['error_sources']        = 'Choose at least one place to look for links.';

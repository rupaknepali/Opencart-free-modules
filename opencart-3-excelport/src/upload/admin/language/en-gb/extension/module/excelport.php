<?php
// Heading
$_['heading_title']             = 'ExcelPort — Product Excel Export & Import';

// Text
$_['text_extension']            = 'Extensions';
$_['text_success']              = 'Success: You have saved ExcelPort settings.';
$_['text_edit']                 = 'ExcelPort Settings';
$_['text_menu']                 = 'ExcelPort';
$_['text_export']               = 'Export Products (.xlsx)';
$_['text_import']               = 'Import Products (.xlsx)';
$_['text_settings']             = 'Default Settings';
$_['text_all']                  = 'All';
$_['text_enabled']              = 'Enabled';
$_['text_disabled']             = 'Disabled';
$_['text_matching_products']    = 'Matching products:';
$_['text_export_help']          = 'Exports a native multi-sheet .xlsx workbook containing all selected product tabs plus a read-only Reference IDs tab. Edit in Microsoft Excel, LibreOffice Calc, or Google Sheets, then upload below.';
$_['text_import_help']          = 'Upload your edited .xlsx file to run a dry-run validation preview first. Database changes run inside a single transaction and only update the worksheets present in the uploaded file.';
$_['text_preview_ready']        = 'Validation passed. Review the summary below and click Apply Import to write changes.';
$_['text_preview_errors']       = 'Validation found errors that must be fixed before importing:';
$_['text_import_done']          = 'Import complete: %d updated, %d created, %d skipped (across %d products).';
$_['text_sheet_descriptions']   = 'Descriptions (multi-language, always included)';
$_['text_sheet_attributes']     = 'Attributes';
$_['text_sheet_options']        = 'Options &amp; Option Values';
$_['text_sheet_discounts']      = 'Quantity Discounts';
$_['text_sheet_specials']       = 'Special Prices';
$_['text_sheet_images']         = 'Additional Images';
$_['text_sheet_rewards']        = 'Reward Points';
$_['text_sheet_seo_urls']       = 'SEO URLs';
$_['text_sheet_reference']      = 'Reference IDs (lookup tab)';

// Entry
$_['entry_status']              = 'Status';
$_['entry_filter_name']         = 'Product Name';
$_['entry_filter_model']        = 'Model';
$_['entry_filter_category']     = 'Category';
$_['entry_filter_manufacturer'] = 'Manufacturer';
$_['entry_filter_status']       = 'Product Status';
$_['entry_product_id_from']     = 'Product ID From';
$_['entry_product_id_to']       = 'Product ID To';
$_['entry_sheets']              = 'Included Sheets';
$_['entry_file']                = 'Excel Workbook (.xlsx)';
$_['entry_create_missing']      = 'Create New Products';
$_['entry_match_by_model']      = 'Match by Model if ID Blank';

// Help
$_['help_create_missing']       = 'When enabled, rows with blank, 0, or temporary (e.g. NEW-1) product_id create new products.';
$_['help_match_by_model']       = 'When product_id is blank, match an existing product by exact model code before creating a new product.';

// Button
$_['button_export']             = 'Download .xlsx Export';
$_['button_preview']            = 'Upload &amp; Preview';
$_['button_apply']              = 'Apply Import';
$_['button_excelport']          = 'ExcelPort';
$_['button_save']               = 'Save';
$_['button_back']               = 'Back';

// Error
$_['error_permission']          = 'Warning: You do not have permission to modify ExcelPort!';
$_['error_upload']              = 'Please select a valid .xlsx file to upload.';
$_['error_extension']           = 'Only .xlsx Excel workbooks are supported.';
$_['error_token']               = 'Preview session expired. Please upload the .xlsx file again.';
$_['error_zip']                 = 'PHP ZipArchive extension is required to read and write .xlsx files.';

<?php
// Heading
$_['heading_title']    = 'Barcode Labels and Scanner';
$_['heading_labels']   = 'Print Barcode Labels';
$_['heading_scan']     = 'Barcode Scanner';

// Menu and buttons
$_['menu_labels']      = 'Print Barcode Labels';
$_['menu_scan']        = 'Barcode Scanner';
$_['button_labels']    = 'Print barcode labels for the ticked products';
$_['button_print']     = 'Print';
$_['button_preview']   = 'Preview and print';
$_['button_add']       = 'Add product';
$_['button_camera']    = 'Use camera';
$_['button_stop']      = 'Stop camera';

// Text
$_['text_extension']   = 'Extensions';
$_['text_success']     = 'Success: You have modified Barcode Labels and Scanner!';
$_['text_edit']        = 'Edit Barcode Labels and Scanner';
$_['text_info']        = 'Prints barcode labels from each product\'s EAN, UPC, SKU or model, and adds a scanner page for finding products and counting stock. Codes are entered on the product\'s Data tab (SKU, UPC, EAN, JAN, ISBN, MPN).';
$_['text_select']      = 'Tick one or more products first.';
$_['text_stock']       = 'Stock updated.';
$_['text_sheet_help']  = 'In the print dialog choose 100% scale (Actual size) and no headers or footers, so the labels line up with the sheet.';
$_['text_mode_find']   = 'Find';
$_['text_mode_add']    = 'Receive: +1 per scan';
$_['text_mode_remove'] = 'Pick: -1 per scan';
$_['text_scan_help']   = 'Click in the box and scan. A USB or Bluetooth scanner types the code and presses Enter, like a keyboard. You can also type a code and press Enter.';
$_['text_camera_help'] = 'Point the camera at a barcode.';
$_['text_log']         = 'Scans this session';
$_['text_none_yet']    = 'Nothing scanned yet.';
$_['text_not_tracked'] = 'Subtract Stock is No for this product, so orders don\'t change its quantity.';
$_['text_disabled']    = 'Disabled';
$_['text_set']         = 'Set';
$_['text_preset_a4-24']      = 'A4, 24 labels (3 × 8, 70 × 37 mm)';
$_['text_preset_a4-40']      = 'A4, 40 labels (4 × 10, 52.5 × 29.7 mm)';
$_['text_preset_a4-65']      = 'A4, 65 labels (5 × 13, 38.1 × 21.2 mm)';
$_['text_preset_letter-30']  = 'US Letter, 30 labels (3 × 10, 2.625 × 1 in)';
$_['text_preset_roll-50x25'] = 'Label printer roll, 50 × 25 mm';
$_['text_preset_roll-57x32'] = 'Label printer roll, 57 × 32 mm';
$_['text_price_auto']  = 'As in the store (with or without tax)';
$_['text_price_inc']   = 'With tax';
$_['text_price_ex']    = 'Without tax';
$_['text_price_none']  = 'Don\'t print the price';
$_['text_source_EAN']  = 'EAN';
$_['text_source_UPC']  = 'UPC';
$_['text_source_SKU']  = 'SKU';
$_['text_source_MODEL'] = 'Model';

// Entry
$_['entry_status']     = 'Status';
$_['entry_source']     = 'Barcode from';
$_['entry_preset']     = 'Label sheet';
$_['entry_name']       = 'Print the product name';
$_['entry_price']      = 'Price on the label';
$_['entry_text']       = 'Print the code under the bars';
$_['entry_product']    = 'Product';
$_['entry_quantity']   = 'Labels';
$_['entry_start']      = 'Start at label';
$_['entry_scan']       = 'Scan or type a code';
$_['entry_mode']       = 'Each scan';

// Help
$_['help_source']      = 'If a product has no code of this type, the next one is used: EAN, UPC, SKU, then the model. 13-digit EANs and 12-digit UPCs with a valid check digit print as EAN-13 / UPC-A; everything else prints as Code 128.';
$_['help_start']       = 'Labels already used on a part-used sheet are skipped. Label 1 is top left, counting across.';
$_['help_preset']      = 'The default sheet on the Print Barcode Labels page.';

// Column
$_['column_product']   = 'Product';
$_['column_code']      = 'Codes';
$_['column_quantity']  = 'Stock';
$_['column_action']    = 'Action';
$_['column_time']      = 'Time';
$_['column_scan']      = 'Scanned';
$_['column_result']    = 'Result';

// Error
$_['error_permission'] = 'Warning: You do not have permission to modify Barcode Labels and Scanner!';
$_['error_warning']    = 'Warning: Please check the form carefully for errors!';
$_['error_code']       = 'Scan or type a code.';
$_['error_not_found']  = 'No product has the code %s.';
$_['error_product']    = 'Product not found.';
$_['error_quantity']   = 'Enter a whole number.';
$_['error_encode']     = '%s was skipped: "%s" can\'t be printed as a barcode. Use letters, digits and common symbols only.';
$_['error_camera']     = 'The camera could not be started.';

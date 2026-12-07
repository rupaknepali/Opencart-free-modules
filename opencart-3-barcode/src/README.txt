Barcode Labels and Scanner for OpenCart 3.0.x
=============================================
Guide: https://webocreation.com/opencart-barcode-labels-scanner/

Install
1. Extensions > Installer: upload barcode.ocmod.zip.
2. Extensions > Extensions > choose Modules: install "Barcode Labels and Scanner", then edit it.
3. Set Status to Enabled, choose where the barcode comes from (EAN, UPC, SKU or Model) and the label sheet. Save.

Use
- Catalog > Print Barcode Labels: add products and quantities, choose the sheet, Preview and print.
- Catalog > Products: tick products and click the barcode button to print their labels.
- Catalog > Barcode Scanner: scan with a USB/Bluetooth scanner (or type a code and press Enter) to find a
  product, receive stock (+1 per scan) or pick stock (-1 per scan).

Codes are the product's SKU, UPC, EAN, JAN, ISBN, MPN (Data tab of the product form) and the Model.
No core files are changed (two events, no OCMOD modification). Uninstalling removes the events and the settings.
Tested on OpenCart 3.0.5.1 (PHP 8.2). Ported from the OpenCart 4 version.

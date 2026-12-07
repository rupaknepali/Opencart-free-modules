Barcode Labels and Scanner for OpenCart 4.1.0.4
================================================
Guide: https://webocreation.com/opencart-barcode-labels-scanner/

Install
1. Extensions > Installer: upload barcode.ocmod.zip and click the green + button.
2. Extensions > Extensions > Modules: install "Barcode Labels and Scanner", then Edit.
3. Turn Status on, choose where the barcode comes from (EAN, UPC, SKU or Model) and the label sheet. Save.

Use
- Catalog > Print Barcode Labels: add products and quantities, choose the sheet, Preview and print.
- Catalog > Products: tick products and click the barcode button to print their labels.
- Catalog > Barcode Scanner: scan with a USB/Bluetooth scanner (or type a code and press Enter) to find a
  product, receive stock (+1 per scan) or pick stock (-1 per scan).

Codes are the product's SKU, UPC, EAN, ... from the product form (Data tab) and the Model.
No core files are changed. Uninstalling removes the two events and the settings.

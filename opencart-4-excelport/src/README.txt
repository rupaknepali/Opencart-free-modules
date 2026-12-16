ExcelPort - Product Excel Export & Import for OpenCart 4.1.0.4
=============================================================

Export all product data into a multi-sheet .xlsx Excel workbook, edit it in
Excel, LibreOffice Calc, or Google Sheets, preview changes safely, and import
them back into OpenCart.

Install:
1. Open Extensions -> Installer and upload excelport.ocmod.zip.
2. Click Install next to ExcelPort.
3. Open Extensions -> Extensions -> Modules, click Install next to ExcelPort,
   then Edit and enable it (or open Catalog -> ExcelPort).

Notes:
- Zero core file edits; uses OpenCart events for the Catalog menu link and the
  Products toolbar shortcut.
- Uses PHP ZipArchive, XMLWriter, and XMLReader (no Composer dependencies).

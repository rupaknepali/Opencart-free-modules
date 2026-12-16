ExcelPort - Product Excel Export & Import for OpenCart 3.0.5.1
=============================================================

Export all product data into a multi-sheet .xlsx Excel workbook, edit it in
Excel, LibreOffice Calc, or Google Sheets, preview changes safely, and import
them back into OpenCart.

Install:
1. Open Extensions -> Installer and upload excelport.ocmod.zip.
2. Open Extensions -> Extensions -> Modules, click Install next to ExcelPort,
   then Edit and enable it (or open Catalog -> ExcelPort).

Notes:
- Zero core file edits and no OCMOD XML modifications; uses OpenCart 3 events
  for the Catalog menu link and the Products toolbar shortcut.
- Uses PHP ZipArchive, XMLWriter, and XMLReader (no Composer dependencies).

Product Documents for OpenCart 3.0.5.1
======================================

Upload PDF manuals, datasheets, certificates and other files once, attach them to one or many
products, and show them in a Documents tab on the product page.

Install
1. Extensions > Installer > Upload productdocs.ocmod.zip.
2. Extensions > Extensions > Modules > Product Documents > Install, then Edit.
3. Set Status to Enabled and Save. Add documents with the Add document button.

No OCMOD XML: the tab is added with an event, so there is nothing to refresh under Modifications.
Files are stored outside the web root in storage/productdocs/ and are served through
index.php?route=extension/module/productdocs/download&document_id=N, which counts downloads.

Uninstalling removes the settings and events but keeps the documents tables and files.

https://webocreation.com/opencart-product-documents-tab/

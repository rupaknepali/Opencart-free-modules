Product Documents for OpenCart 4.1.0.4
======================================

Upload PDF manuals, datasheets, certificates and other files once, attach them to one or many
products, and show them in a Documents tab on the product page.

Install
1. Extensions > Installer > Upload productdocs.ocmod.zip, then click Install.
2. Extensions > Extensions > Modules > Product Documents > Install, then Edit.
3. Set Status to Enabled and Save. Add documents with the Add document button.

Files are stored outside the web root in storage/productdocs/ and are served through
index.php?route=extension/productdocs/module/productdocs.download&document_id=N, which counts downloads.

Uninstalling removes the settings and events but keeps the documents tables and files, so a
reinstall brings the documents back. Delete the documents first if you want them gone.

https://webocreation.com/opencart-product-documents-tab/

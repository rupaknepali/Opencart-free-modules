AI Visual Search & "Shop by Photo" Matcher for OpenCart 3.0.x (aivisualsearch)
==============================================================================

Allows shoppers to upload a photo (or select a color swatch + style hint) and
immediately match in-stock products ranked by GD dominant RGB color distance +
optional OpenAI / Gemini Vision keyword extraction + catalog tags.

Installation:
1. Upload the contents of upload/ to your OpenCart 3 root directory (or upload
   aivisualsearch.ocmod.zip in Extensions -> Installer).
2. In Admin -> System -> Users -> User Groups -> Administrator, grant Access and
   Modify permissions for extension/module/aivisualsearch.
3. Go to Extensions -> Extensions -> Modules -> AI Visual Search & Shop by Photo
   and click Install (+).
4. Click Edit, enable the module, click "Rebuild Visual Index", and open the
   Storefront camera button next to Search!

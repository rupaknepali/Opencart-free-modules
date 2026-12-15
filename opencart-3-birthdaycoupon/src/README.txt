Birthday Coupons for OpenCart 3.0.5.1
https://webocreation.com/opencart-birthday-coupons/

1. Customers > Custom Fields: add a field named Birthday, type Date, location Account, status Enabled,
   and tick the customer groups that should see it.
2. Extensions > Installer: upload birthdaycoupon.ocmod.zip.
3. Extensions > Extensions > Modules: install Birthday Coupons, then edit it.
4. Choose the birthday field, set the discount, check the email text, set Status to Enabled and save.
5. Optional: call the cron URL on the settings page once a day or once an hour.

No core files are changed and there is no OCMOD XML. Two events are added:
catalog/controller/common/footer/before and catalog/model/extension/total/coupon/getCoupon/after.

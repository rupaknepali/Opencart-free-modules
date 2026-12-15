Birthday Coupons for OpenCart 4.1.0.4
https://webocreation.com/opencart-birthday-coupons/

1. Customers > Custom Fields: add a field named Birthday, type Date, location Account, status Enabled,
   and tick the customer groups that should see it.
2. Extensions > Installer: upload birthdaycoupon.ocmod.zip and click Install.
3. Extensions > Extensions > Modules: install Birthday Coupons, then edit it.
4. Choose the birthday field, set the discount, check the email text, switch Status on and save.
5. Optional: call the cron URL on the settings page once a day or once an hour.

No core files are changed. Two events are added: catalog/controller/common/footer/before and
catalog/model/marketing/coupon.getCoupon/after.

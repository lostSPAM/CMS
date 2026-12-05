# LostSpam for Magento 2 / Adobe Commerce

Copy this module to `app/code/LostSpam/AntiSpam`, enable it with the normal
Magento module workflow, then open **Stores > Configuration > LostSpam**.
Entering a key and saving performs activation plus a live license check; a bad
key or unreachable service prevents the configuration save with a clear admin
error. The API endpoint itself is internal.

The frontend pre-dispatch observer covers core Contact, customer registration,
reviews, checkout/returns, Amasty Custom Form, Mageplaza Custom Form, Blue Form
Builder and ordinary custom POST controllers. A mail plugin prefixes subjects
inside the same request. Delete mode stops the controller before normal storage
or mail.

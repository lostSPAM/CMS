# LostSpam for OpenCart

`opencart-3/` is the OpenCart 3.x installation source. Package its `upload`
directory and `install.json`, install it through Extensions, then enable and
configure **Extensions > Modules > LostSpam**. The settings page activates and
tests the license.

The registered `catalog/controller/*/before` event checks every front-end POST
controller before core or extension code runs. It therefore covers Contact,
registration, reviews, returns, checkout, Journal/custom forms and other
ordinary OpenCart form extensions. The production API endpoint is internal.
The included OCMOD change prefixes subjects produced by core code even when a
form has no editable `subject` field.

The OpenCart 4.x namespaced package is in `opencart-4/`.

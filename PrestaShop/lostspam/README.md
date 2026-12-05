# LostSpam for PrestaShop

Install the `lostspam` directory as a module, configure it in Modules Manager,
enter the activation/API key and click **Save and test API and license**.

The module checks front-office POST requests before their controller runs. This
covers core Contact, account registration, checkout, product reviews/comments,
returns, Contact Form 7/Creative Elements-style modules and custom modules that
use the normal front controller. It prefixes subjects in
`actionEmailSendBefore`; Delete mode stops processing. The endpoint is internal.

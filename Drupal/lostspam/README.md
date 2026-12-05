# LostSpam for Drupal

Place `lostspam` in `modules/custom`, enable it, and open
`/admin/config/system/lostspam`. Enter the activation/API key and click
**Save and test API and license**.

The module attaches a server-side validation callback to public Drupal Form API
forms, including core Contact, registration, comments, Webform and custom Form
API modules. It prefixes outgoing subjects through `hook_mail_alter`. Delete
mode stops submit handlers before mail or storage. The API endpoint is internal.

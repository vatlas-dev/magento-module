# Changelog

## 1.0.0 - 2026-12-08

First version.

- Magento's VAT checks (customer group assignment) go through vatlas instead of VIES SOAP.
- `vat_number_resolve_fallback` event: other modules can ask vatlas for a company they could not check.
- `bin/magento vatlas:vat:lookup` command.
- "Test API key" button in the configuration, with the quota left this month.
- Answers cached in their own cache type, `vatlas_lookup`, switched on at install.
- "Check VAT number" button on the storefront: checkout, registration, account and address book. Fills in the company and an empty address. Limited per session and per IP address.
- Customers > VAT Numbers: every number seen in orders and addresses, with its last status, checked again in the background by cron, by hand, or all at once. Malformed numbers are not checked again.
- `bin/magento vatlas:vat:revalidate` command.
- VAT number column in the order grid, VAT number box on the order page.
- Customers > VAT Audit Trail: every answer vatlas gave to the shop's lookups, kept in Magento for as long as set (ten years by default), with a filter, a CSV export and links to the vatlas audit trail.
- API key kept out of `app/etc/config.php` by `app:config:dump`.
- Follows the Magento coding standard (PHP, templates, XML, JavaScript, LESS), checked by the CI on PHP 8.1 to 8.4.
- Translations: Czech, Dutch, French, German, Italian, Polish, Portuguese (Portugal and Brazil), Romanian, Spanish, Swedish.

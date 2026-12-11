# vatlas for Magento

Magento 2 module that checks VAT numbers with [vatlas](https://vatlas.dev) instead of the VIES SOAP service.

Once you enter your vatlas API key, Magento's own VAT checks go through vatlas. Those are the checks that put B2B customers in the right customer group, on address save and at checkout. For several EU countries vatlas also reads the national company register, so it can still answer when VIES is down, and it gives a company name for German numbers, which VIES does not. It covers 45 countries, including the UK, Switzerland and Norway.

Other VAT modules can also ask this one to look up a number they could not check, through the `vat_number_resolve_fallback` event described below.

![Customers > VAT Numbers: every VAT number the shop has seen, with its status, company, address and the register that answered](screenshots/admin-vat-numbers.png)

Requires Magento Open Source, Adobe Commerce or Mage-OS 2.4, and PHP 8.1 or later.

## Install

```bash
composer require vatlas/magento-module
bin/magento setup:upgrade
```

Then go to **Stores > Configuration > Customers > Vatlas VAT Lookup** and paste your API key, or set it from the command line:

```bash
bin/magento config:set vatlas/general/api_key vtl_live_...
```

You get a key from the [vatlas console](https://console.vatlas.dev).

In production mode, also run `bin/magento setup:di:compile` and `bin/magento setup:static-content:deploy`, as for any module.

## Usage

### Configuration

The module does nothing until a key is set. **Enabled** turns it off without removing the key. **Test API key** checks the key without using a lookup and shows how many lookups you have left this month.

![The module's configuration page in Stores > Configuration > Customers > Vatlas VAT Lookup](screenshots/admin-configuration.png)

| Setting | Default | What it does |
|---|---|---|
| API URL | `https://api.vatlas.dev` | Change it only if you host [vatlas](https://github.com/vatlas-dev/vatlas) yourself. |
| Timeout | 5 s | Lookups run while the customer waits. |
| Ask for a VIES consultation number | Yes | For EU numbers, asks VIES first, so the answer carries a consultation number you can keep as proof for a tax audit. When VIES gives none or is down, the answer comes from the other sources, without one. |
| Keep answers for | 24 h | A number already looked up is not sent again during this time. Answers are kept in the `vatlas_lookup` cache type. |
| Replace Magento's VIES check | Yes | See below. |
| Answer fallback requests from other modules | Yes | See below. |
| "Check" button on the storefront | Yes | See below. |
| Storefront checks per visitor per hour | 10 | Limits how many checks one visitor can make with the button. Visitors behind the same IP address can make ten times as many together. |
| Check in the background | Yes | See [Tracked VAT numbers](#tracked-vat-numbers). |
| Check again after | 30 days | 0 checks each number once only. |
| Numbers per run | 20 | How many numbers the cron job checks every 15 minutes. |
| Keep an audit trail in Magento | Yes | See [Audit trail](#audit-trail). |
| Keep answers for | 3650 days | How long Magento keeps an answer. 0 keeps it forever. |

Every setting can differ per website or store view, except the revalidation and audit trail ones, which apply to the whole shop. Checks made outside a store view use the default scope: the background revalidation, the admin buttons, Magento's checks from the admin, which does not say which store they are for, and the command line without `--store`. **Test API key** tests the key and URL of the scope the configuration page shows, including a key or URL typed but not saved yet. To test the saved key with another URL, type the key again: the saved key is only sent to the saved URL.

### Magento's VAT checks

Magento checks VAT numbers when **Customers > Customer Configuration > Create New Account Options > Enable Automatic Assignment to Customer Group** is on. It does this:

- when a customer saves an address with a VAT number,
- at checkout, if **Validate on Each Transaction** is on,
- from the **Validate VAT Number** buttons in the admin.

With this module, all of these use vatlas. Magento then assigns the group as usual. The order and quote addresses keep the result in `vat_is_valid`, `vat_request_id` (the VIES consultation number, when there is one) and `vat_request_date` (when vatlas answered, in UTC; for an answer from the cache, when it was first given).

How vatlas answers map to Magento's result:

| vatlas answer | Magento result |
|---|---|
| Company found, status `active` | Valid |
| Company found, status `inactive` or `not_registered` | Invalid |
| Number not registered, or malformed | Invalid |
| Company found, status `unknown` | Validation error |
| VIES down, quota used up, wrong key, timeout | Validation error |

On a validation error, Magento puts the customer in the group set for errors and does not treat the number as valid or invalid. A status is `unknown` when a registry knows the company but not whether its VAT number is active, as with the German Peppol directory.

Magento only checks addresses in EU countries. Numbers from other countries can still be looked up from the command line, from your own code, or through the fallback event.

### Storefront button

A **Check VAT number** button appears under VAT number fields: in the checkout addresses, on the registration form, on the account page and in the address book. The customer gets an answer at once, and a valid number fills in the company name. If the address is still empty, the street, postcode, city and country are filled in too. The script loads on those pages only.

![The Check VAT number button at checkout: the number is valid and the company and address are filled in](screenshots/storefront-checkout.png)

<p>
  <img src="screenshots/storefront-registration.png" alt="The button on the registration form" width="32%">
  <img src="screenshots/storefront-account-edit.png" alt="The button on the account page" width="32%">
  <img src="screenshots/storefront-address-book.png" alt="The button in the address book" width="32%">
</p>

The button works with the Luma and Blank themes and the themes built on them. It does not work with Hyvä, which does not load RequireJS scripts.

Checks are limited per visitor session and, ten times higher, per IP address, so a script that drops its cookies is still held back. Behind a reverse proxy or a CDN, make sure Magento sees the visitor's address (the `x-forwarded-for` header set in `app/etc/env.php`), or every visitor shares one IP limit.

Magento hides VAT number fields by default. To show them, set **Customers > Customer Configuration > Name and Address Options > Show Tax/VAT Number** (registration and account) and **Create New Account Options > Show VAT Number on Storefront** (addresses).

A failed check never blocks the customer: the message says the number cannot be checked right now, and the form can still be sent.

### Tracked VAT numbers

**Customers > VAT Numbers** lists every number the shop has seen in orders and customer addresses, and the numbers looked up from the command line, from your own code or through the fallback event. Numbers only typed in the storefront button are not added: the button updates a number already listed, but visitors cannot fill the list. Each row shows the last known status, the company and address the register gave, the VIES consultation number when there is one, the date of the last check and of the next one.

The list belongs to the whole shop and is checked with the default configuration. A store view set to another API URL, such as a test server, does not change it: the numbers it looks up are added, and checked with the default URL.

- New numbers are checked in the background by a cron job that runs every 15 minutes. Each number is then checked again after the delay set in the configuration, so a company that closes shows up as invalid.
- A malformed number (wrong length, unknown prefix, bad checksum) is never checked again: it cannot become valid. A number no register knows is checked again like the others, since a new company can take time to show up.
- A failed check (VIES down, timeout) keeps the last known status and is retried after an hour, then two, four, up to a day.
- **Check now** (mass action) checks up to 10 of the selected numbers right away, and leaves the rest to the cron job.
- **Check all again** checks 10 numbers right away, and leaves the rest to the cron job. Malformed numbers are left out: select them and use **Check now** to check them anyway.
- When the background checks are off, the numbers left wait for the next click or the command below.
- A wrong API key or a used up quota stops the run until the next one.

The background checks need the Magento cron. Without it, run them by hand:

```bash
bin/magento vatlas:vat:revalidate          # the numbers that are due
bin/magento vatlas:vat:revalidate --all    # every number, except the malformed ones
```

Each run checks at most 100 numbers; `--limit` changes that. With `--all`, the numbers past the limit are left due, for the next run or the cron job.

### Orders

The order grid has a **VAT Number** column with the billing VAT number and its status. The order page has a **VAT Number** box: status, company, address, register, consultation number, the date of the last check, and a **Check again** button. When **Validate on Each Transaction** is on, the box also shows what Magento recorded when the order was placed.

![The VAT Number column in the order grid](screenshots/admin-order-grid.png)

![The VAT Number box on the order page](screenshots/admin-order-view.png)

### Audit trail

Magento records every answer vatlas gives to its lookups: the VAT number, the date, the result or error code, the company, the register and the date of its data, the VIES consultation number when there is one, the store view, and the response body exactly as vatlas sent it. Answers stay for as long as you set (ten years by default), so you can show one to a tax auditor years later. A cron job deletes older ones once a day.

Only calls to vatlas are recorded. An answer read from the Magento cache is not, since vatlas was not asked; set the cache lifetime to 0 if every check must leave a row. A call that never reached vatlas (network error, no key) has no answer to record either.

**Customers > VAT Audit Trail** lists the answers, newest first, with a filter by VAT number. **Export CSV** downloads them with the current filter, response bodies included. vatlas keeps its own audit trail of your account, which also has the calls made outside Magento: a link above the table opens it in the vatlas console, and each row links to the answers for its number there.

![Customers > VAT Audit Trail](screenshots/admin-vat-audit-trail.png)

### Command line

```bash
bin/magento vatlas:vat:lookup FR40303265045
bin/magento vatlas:vat:lookup 40303265045 --country FR
bin/magento vatlas:vat:lookup FR40303265045 --store 2   # with the configuration of store view 2
bin/magento vatlas:vat:revalidate --limit 50
```

`vatlas:vat:lookup` prints the company and returns 0 when the number is active, 1 otherwise. `vatlas:vat:revalidate` is described in [Tracked VAT numbers](#tracked-vat-numbers).

### From your own code

Inject `Vatlas\VatLookup\Api\LookupServiceInterface`:

```php
try {
    $company = $this->lookupService->lookup('FR40303265045');
    $company->isActive();          // true
    $company->getName();           // "SODIMAS"
    $company->getFormattedAddress();
    $company->getProofValue();     // VIES consultation number, or null
} catch (\Vatlas\VatLookup\Exception\NotRegisteredException $e) {
    // no registry knows this number
} catch (\Vatlas\VatLookup\Exception\ApiException $e) {
    // vatlas could not answer: $e->getErrorCode() says why
}
```

The number needs its country prefix. Spaces, dots and dashes are fine. `refresh()` takes the same arguments and skips the cache.

### Fallback event for other VAT modules

A VAT module that cannot check a number (a country it does not cover, or VIES not answering) can dispatch `vat_number_resolve_fallback`. This module looks the number up and writes what it finds into the transport object:

```php
$transport = new \Magento\Framework\DataObject(['resolved' => false]);
$this->eventManager->dispatch('vat_number_resolve_fallback', [
    'country_code' => 'FR',
    'vat_number' => '40303265045',
    'reason' => 'source_unavailable', // or 'unsupported_country'
    'store_id' => $storeId,            // null for the current store
    'transport' => $transport,
]);

if ($transport->getData('resolved')) {
    $transport->getData('name');    // "SODIMAS"
    $transport->getData('address'); // "11 RUE AMPERE, 26600 PONT-DE-L'ISERE, FR"
}
```

When the company is found, the transport gets these keys:

| Key | Content |
|---|---|
| `resolved` | `true` |
| `source` | `vatlas` |
| `status` | `active`, `inactive`, `not_registered` or `unknown` |
| `name`, `legal_form` | Company name and legal form |
| `address` | The whole address on one line |
| `street` | Address lines, as an array |
| `postcode`, `city`, `address_country` | Address parts |
| `registry` | The registry that answered, such as `SIRENE` or `VIES` |
| `proof` | VIES consultation number, or null |

When no registry knows the number, `resolved` stays `false` and `status` is `not_registered`. When vatlas cannot answer, the transport is left untouched and the error is logged. The observer never throws.

What the caller does with the answer is up to the caller. We suggest using it to fill in the company details and keeping the number unvalidated unless the answer carries a proof.

The event name has no vendor prefix on purpose: any module can dispatch it and any module can answer it. If you answer it in your own module, leave the transport alone when `resolved` is already `true`.

## Development

```bash
composer config repositories.mage-os composer https://repo.mage-os.org/
composer install --no-plugins
```

The Mage-OS repository provides the Magento packages without an Adobe account.

### Tests

```bash
vendor/bin/phpunit
```

To run them against a Magento install instead, set `MAGENTO_ROOT` to its root folder.

### Coding standards

```bash
vendor/bin/phpcs                                     # PSR-12
vendor/bin/phpcs --standard=phpcs-magento.xml.dist   # Magento coding standard
```

The second one is the standard the Adobe Commerce Marketplace checks a module against. It covers PHP, templates, XML, JavaScript and LESS. Both must report nothing; the CI runs them with the tests. `vendor/bin/phpcbf` with the same options fixes part of what they report.

## License

MIT, see [LICENSE](LICENSE).

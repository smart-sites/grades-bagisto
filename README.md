# Grades.com Reviews for Bagisto

Ask every customer for a review after a completed order, straight from your Bagisto store, and show your
reviews on your storefront. When an order is **completed**, this extension queues one review request through
[Grades.com](https://www.grades.com), which emails (or texts) the customer a link to your review page on
Google and the other review sites you chose. An optional Grades.com reviews widget shows your reviews from
Google and other sites on product pages or on every page.

- Works with Bagisto 2.3, 2.4 and 2.5 (Laravel 11, 12 and 13; PHP 8.2 or newer).
- Off until an administrator turns it on.
- The same request for every customer: no rating question first, no filtering by satisfaction, nothing
  offered in return.
- At most one request per customer within a window you choose (90 days by default), and one per order.
- No review text, email address or phone number is stored by the extension.

## Install

```bash
composer require gradescom/bagisto-grades-reviews
php artisan migrate
php artisan optimize:clear
```

The service provider is discovered automatically. Until the package is listed on Packagist you can install it
from GitHub:

```bash
composer config repositories.grades-bagisto vcs https://github.com/smart-sites/grades-bagisto
composer require gradescom/bagisto-grades-reviews:dev-main
```

Review requests go out from a queued job, and failed attempts are retried by Laravel's scheduler. Make sure the
scheduler runs every minute (`* * * * * php /path/to/bagisto/artisan schedule:run`) and, for a busy store, run a
queue worker (`QUEUE_CONNECTION=database` and `php artisan queue:work`). With Bagisto's default `sync` queue the
request is sent while the order is saved, which also works.

## Set up

1. You need a Grades.com account: https://www.grades.com
2. Open https://my.grades.com/connect and create an API key with the `reviews:write` and `companies:read`
   scopes. It starts with `gk_live_`.
3. In the Bagisto admin, open **Configure > Grades.com Reviews**.
4. Paste the key into **Grades.com API key** and save. It is encrypted with your application key right after
   the save and never shown again.
5. Run `php artisan grades:businesses`. It lists the businesses your key can reach; copy the right one into
   **Business ID** and save. The command reads only, it sends nothing.
6. Set **Wait before sending (hours)**, 0 to 720 (default 24), and **Ask the same customer at most once every
   (days)**, 1 to 365 (default 90).
7. Turn on **Send review requests** and save.

The wording, the review sites, the reminders and the sender name come from your campaign in Grades.com
(**Review Generation** in https://my.grades.com).

## What happens when an order changes status

| Situation | What the extension does |
|---|---|
| Sending is off, or no valid Business ID | Nothing |
| The new status is not `completed` | Nothing |
| The order already has a request | Nothing (one request per order) |
| The customer has no email address and no phone number | Logs the order as skipped, sends nothing |
| The customer was asked within the window | Logs the order as skipped, sends nothing |
| Otherwise | Logs one row and queues a job after the database commit |
| The order is later refunded (`closed`) or canceled | Stops the request if it has not gone out yet |

The job sends the request to Grades.com and records the result in the `grades_review_requests` table: queued
(with the Grades.com request ID), or why not (for example the customer opted out, was asked recently at
Grades.com, or the plan's monthly limit was reached). If Grades.com cannot be reached, the scheduler tries again
every hour, three times at most. A declined or failed request does not count for the window. Rows are cleared
after 365 days.

## What data is sent to Grades.com

One `POST https://app.grades.com/api/v1/companies/{business}/review-requests` per completed order, with:

| Field | Value |
|---|---|
| `contact.name` | The customer's first and last name on the order |
| `contact.email` | The customer email on the order |
| `contact.phone` | The billing phone, else the shipping phone |
| `contact.external_id` | `bagisto:customer:<customer ID>`, or for a guest `bagisto:guest:` + a hash of the email |
| `external_ref` | `bagisto:order:<order ID>`; the same reference never sends twice |
| `delay_minutes` | Your wait, in minutes |

Nothing else: no amounts, items, addresses or notes. The API key goes only in the `Authorization` header.
Grades.com texts a customer only when that customer's consent to texts is on record in Grades.com, and every
message has an unsubscribe link or STOP. When an order is refunded or canceled, the extension calls
`POST .../review-requests/{id}/cancel` for its request.

Stored in Bagisto, in `grades_review_requests`: the order ID, a customer key (the customer ID, or for a guest a
hash of the email), the status, the Grades.com request ID and the result message. No email address, phone
number or review text.

## Storefront reviews widget

1. In Grades.com, open [Review Widgets](https://my.grades.com/review-widgets), choose a design and copy its code.
2. In **Configure > Grades.com Reviews > Storefront reviews widget**, turn on **Show the widget**, choose where
   (product pages below the description, product pages at the end, or every page above the footer) and paste
   the code.

Only the widget settings in the code are kept (for example `data-grades-widget` and `data-key`); scripts and
other markup are dropped. The widget loader `https://app.grades.com/embed/widget.js` is added once per page.
Reviews update on their own, so new reviews appear without editing your theme.

## Tests

The tests run without a Bagisto install: small stand-in tables with Bagisto's column names and `Http::fake()`
for the Grades.com API, so nothing is sent to anyone.

```bash
composer install
vendor/bin/phpunit
```

## Support

support@grades.com - https://www.grades.com

## License

MIT

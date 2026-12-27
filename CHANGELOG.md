# Changelog

## 1.0.0 - 2026-12-27

- First release: one review request per completed order (off until enabled, same request for every customer,
  one request per customer per window), stopped when the order is refunded or canceled.
- Admin configuration in Configure > Grades.com Reviews, with the API key encrypted after each save.
- `php artisan grades:businesses` to test the connection and find the Business ID.
- Optional storefront reviews widget on product pages or every page.

# Brand Sales Analytics for WooCommerce

WordPress plugin that adds an admin dashboard page to show WooCommerce sales graphs grouped by `product_brand` taxonomy.


![Brand Sales Analytics for WooCommerce](https://neevalex.com/wp-content/uploads/2026/04/woo-brand-sales-scaled.jpg "Brand Sales Analytics for WooCommerce")


## Features

- Revenue by brand graph
- Units sold by brand graph
- Best-selling product per brand with unit count
- Order status filter (include/exclude statuses)
- Comparison mode (current period vs previous period)
- CSV export for the active filter set
- Date filtering:
  - Any custom date range
  - Specific date
  - Month
  - Year

## Requirements

- WordPress 6.0+
- WooCommerce active
- `product_brand` taxonomy available (from your brand plugin or custom code)

## Installation

1. Copy `woo-brand-sales` folder into `wp-content/plugins/`
2. Activate **Brand Sales Analytics for WooCommerce** in WordPress admin
3. Open **Brand Sales** menu in admin

## Notes

- Default statuses are `processing` and `completed`, but you can choose any statuses.
- When comparison is enabled, charts show current and previous-period datasets.
- CSV export includes current metrics and previous-period deltas (if comparison is enabled).
- If no `product_brand` taxonomy exists, the page will show an error response from AJAX.

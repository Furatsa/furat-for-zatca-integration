# Furat for Zatca Integration

Production-oriented WooCommerce plugin that synchronizes customers, products/items, invoices, payments, refunds, and webhook events with the Furat billing API.

## Requirements

- PHP 8.2+
- WordPress 6.5+
- WooCommerce with Action Scheduler
- Furat API access token

## Configuration

Go to `WooCommerce > Settings > Furat` and configure:

- API Base URL, for example `https://{domain}.furat.sa/api/invoicing/v1`
- API token
- Environment
- Sync mode
- Enabled sync areas
- Webhook secret
- Default tax rate
- Default payment type and currency IDs
- Order statuses that create invoices

Webhook URL:

`/wp-json/furat/v1/webhook`

## Queue

All background work uses WooCommerce Action Scheduler. The plugin does not use WP Cron for customer, item, invoice, payment, refund, webhook, or retry processing.

## HPOS

The plugin declares compatibility with WooCommerce High-Performance Order Storage and uses WooCommerce CRUD APIs for order metadata.

## Documentation

- `docs/api-map.md`
- `docs/installation.md`
- `docs/configuration.md`
- `docs/developer-hooks.md`
- `docs/qa-checklist.md`

## External Services

This plugin connects to the Furat API to issue and manage ZATCA-compliant invoices.

Data sent:
- Invoice data
- Customer information
- Tax information

When:
- When creating or syncing invoices

Service provider:
https://furat.sa

Privacy Policy:
https://furat.sa/ar/privacy-policy

Terms of Service:
https://furat.sa/ar/terms-and-conditions
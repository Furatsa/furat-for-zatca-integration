# Furat for Zatca Integration

Furat for Zatca Integration is a Woocommerce Plugin solution for managing and issuing electronic invoices compliant with Zakat, Tax and Customs Authority (ZATCA) requirements in Saudi Arabia. It streamlines the creation of e-invoices and tax invoices, ensuring full adherence to Saudi e-Invoicing regulations.

## Key Features

* **ZATCA Compliance:** Create and manage electronic invoices fully compliant with ZATCA regulations (Phase 1 & Phase 2).
* **Tax Invoices:** Issue standard tax invoices and simplified tax invoices effortlessly.
* **QR Codes:** Automatically generate QR codes for invoices as per ZATCA requirements.
* **Real-time Monitoring:** Track the status of your invoices and payments instantly.
* **Resource Management:** Easily manage customers, products, and services.
* **Financial Reporting:** Access detailed reports and statistics for informed decision-making.
* **Automation:** Minimize human errors through comprehensive workflow automation.
* **Integrations:** Connect seamlessly with various payment systems.
* **Universal Access:** Access your data securely from anywhere at any time.

## Target Audience

* Companies and Institutions.
* E-commerce stores.
* Service providers and freelancers.
* Entrepreneurs.
* Accountants and financial managers.

## Requirements

- PHP 8.2+
- WordPress 6.5+
- WooCommerce (HPOS Compatible)
- Action Scheduler (included with WooCommerce)
- Furat API access token (obtainable from [furat.sa](https://furat.sa))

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

`/wp-json/furafoza/v1/webhook`

## Queue

All background work uses WooCommerce Action Scheduler for reliable synchronization. The plugin does not use WP Cron for customer, item, invoice, payment, refund, webhook, or retry processing.

## HPOS

The plugin is fully compatible with WooCommerce High-Performance Order Storage (HPOS) and uses WooCommerce CRUD APIs for managing order metadata.

## Documentation

- `docs/api-map.md`
- `docs/installation.md`
- `docs/configuration.md`
- `docs/developer-hooks.md`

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

# Furat API Map

Source documents:

- Postman Collection: `Furat API Collection`
- Arabic PDF: `Third-Party API — دليل تكامل الطرف الثالث`

Base URL:

- Default documented base URL: `https://your-domain.com/api/invoicing/v1`
- All configured requests append the endpoint paths below.

Authentication:

- Header: `Authorization: Bearer {access_token}`
- Header: `Accept: application/json`
- JSON writes use `Content-Type: application/json` unless attachments are added later.

## Common Lookups

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Currencies | GET | `/app/currencies` | Use returned `id` as `currency_id`. |
| Tax constants | GET | `/app/tax-constants` | Provides tax types, tax codes, and rates. |
| Payment types | GET | `/app/paymentTypes` | Use returned `id` as `payment_type_id`. |

## Customers

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Search customer | GET | `/app/customers-by-name?name={search_term}` | Used before creating customers to avoid duplicates. |
| Create customer | POST | `/app/add-customer` | Creates a new customer. |

Create customer fields include `name_ar`, `name_en`, `tax_number`, `phone`, `email`, `address`, `buildingNumber`, `district`, `city`, `mailbox`.

## Items

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| List items | GET | `/app/items` | Supports `per_page`. |
| Create item | POST | `/app/items` | Creates a product/service. |
| Get item | GET | `/app/items/{id}` | Gets a specific item. |
| Update item | PUT | `/app/items/{id}` | Updates item fields. |

Item fields include `name`, `price`, `description`, `cost`, `barcode`, `tax_ids`, `item_category_id`, `stock_management`, `account_id`, `reorder_level`.

## Invoices

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| List invoices | GET | `/app/invoices` | Supports `per_page`, `start_date`, `end_date`. |
| Create invoice | POST | `/app/invoices` | Creates invoice with customer and item IDs. |
| Get invoice | GET | `/app/invoices/{id}` | Reads invoice status and totals. |
| Search invoice by reference | GET | `/app/invoices/reference/{reference}` | Used for idempotency where available. |

Invoice fields include `customer_id`, `branch_id`, `date`, `delivery_date`, `currency_id`, `currency_rate`, `notes`, `terms`, `is_recurring`, `items`, optional `payments`, optional `transaction`.

Item line fields include `id`, `quantity`, `price`, `tax`, `description`, `tax_type`, `tax_code`, `tax_description`.

## Payments / Transactions

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Create transaction | POST | `/app/transactions` | Records a payment against an invoice payment id. |

Transaction fields include `refrence_id`, `amount`, `payment_type_id`, `payment_id`, `isPaid`, `description`, `transaction_date`.

## Refunds

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Create refund | POST | `/app/refunds` | Creates refund against original transaction. |

Refund fields include `amount`, `reason`, `transaction_id`, optional `refund_type`, optional refunded `items`.

## Response Codes

| Code | Meaning |
| --- | --- |
| 200 | Success |
| 201 | Created |
| 401 | Invalid or expired token |
| 403 | Forbidden |
| 404 | Not found |
| 422 | Validation error |
| 500 | Internal server error |

## Open Questions

- The supplied API documents do not define Furat webhook event signature header names. The plugin supports common headers `X-Furat-Signature` and `X-Hub-Signature-256` using HMAC SHA-256 until Furat confirms the exact header.
- The transaction endpoint requires `payment_id` from invoice payments. When Furat does not return a payment schedule ID, the plugin falls back to invoice ID and records a retryable failure if the API rejects it.
- Product lookup by SKU/barcode is not documented. The plugin stores local Furat item IDs and uses list/search fallback only where the API response allows it.


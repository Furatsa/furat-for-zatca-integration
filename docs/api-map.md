# Furat API Map

Source documents:

- Postman Collection: `Furat API Collection`
- Arabic PDF: `Third-Party API — دليل تكامل الطرف الثالث`

Base URL:

- Default documented base URL: `https://{domain}.furat.sa/api/invoicing/v1`
- All configured requests append the endpoint paths below.

Authentication:

- Header: `Authorization: Bearer {access_token}`
- Header: `Accept: application/json`
- JSON writes use `Content-Type: application/json`.

## Common Lookups

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Currencies | GET | `/app/currencies` | Used for currency lookups and dropdowns. |
| Tax constants | GET | `/app/tax-constants` | Provides tax types and exemption reasons for tax-rate mapping. |
| Payment types | GET | `/app/paymentTypes?per_page=100` | Used for payment gateway mapping. The plugin requests 100 records. |

## Customers

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Search customer | GET | `/app/customers-by-name?name={search_term}` | Used before creating customers to avoid duplicates. |
| Create customer | POST | `/app/add-customer` | Creates a new customer from a WordPress user or order billing details. |

Customer payload used by the plugin:

- Shared fields: `name_ar`, `name_en`, `tax_number`, `phone`, `email`, `address`, `buildingNumber`, `district`, `city`, `mailbox`
- User sync only: `customer_type_id` with value `8`
- Empty strings and `null` values are filtered out before sending

Name fallback rules:

- `name_ar` uses the Arabic name when Arabic characters are present, otherwise `العميل رقم #{id}`
- `name_en` uses the English name when Latin characters are present, otherwise `Customer #{id}`

## Items

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| List items | GET | `/app/items` | Used when the plugin needs the item catalog. |
| Create item | POST | `/app/items` | Creates a product/service. |
| Get item | GET | `/app/items/{id}` | Gets a specific item. |
| Update item | PUT | `/app/items/{id}` | Updates item fields. |

Item payload used by the plugin:

- `name`
- `price`
- `description`
- `barcode`
- `stock_management`
- `reorder_level`

The plugin does not currently send optional fields such as `cost`, `tax_ids`, `item_category_id`, or `account_id`.

## Invoices

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Create invoice | POST | `/app/invoices` | Creates invoice with customer, item, payment, and transaction data. |
| Get invoice | GET | `/app/invoices/{id}` | Reads invoice status and totals. |
| Search invoice by reference | GET | `/app/invoices/reference/{reference}` | Used for idempotency lookups. |

Invoice payload used by the plugin:

- `customer_id`
- `currency_id`
- `currency_rate`
- `date`
- `delivery_date`
- `tax_type`
- `tax`
- `tax_code`
- `tax_description`
- `paymentsCount`
- `webhook`
- `items`
- `payments`
- `transaction`
- `discountsCharges`
- `hasValidDiscountsCharges`

Embedded invoice item fields:

- `id`
- `name`
- `price`
- `quantity`
- `tax`
- `description`
- `taxType`
- `tax_type`
- `tax_code`
- `tax_description`

Embedded payment schedule fields:

- `due_date`
- `vat`
- `price_before_vat`
- `price_after_vat`
- `description`
- `is_include_tax`
- `percentage`
- `total`

Embedded transaction fields in the invoice payload:

- `amount`
- `payment_type_id`
- `transaction_date`
- `description`

Embedded discounts/charges fields:

- `type`
- `value_type`
- `value`
- `reason`
- `tax_type`
- `tax_code`
- `tax_description`
- `vat_percentage`
- `tax_percentage`
- `amount`
- `calculated_amount`
- `is_item_discount`

Date fields are sent in UTC using `Y-m-d H:i:s`.

The plugin only includes order items that already have a stored Furat item ID. If no mapped items are available, invoice sync is skipped.

## Payments / Transactions

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Create transaction | POST | `/app/transactions` | Records a payment against an invoice payment id. |

Transaction payload used by the plugin:

- `refrence_id` (spelled exactly this way in code)
- `amount`
- `payment_type_id`
- `payment_id`
- `isPaid`
- `description`
- `transaction_date`

## Refunds

| Name | Method | Path | Notes |
| --- | --- | --- | --- |
| Create refund | POST | `/app/refunds` | Creates refund against the original transaction. |

Refund payload used by the plugin:

- `amount`
- `reason`
- `transaction_id`

The plugin does not currently send optional refund fields such as `refund_type` or refunded `items`.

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

## Integration Notes

- The supplied API documents do not define Furat webhook signature header names. The plugin accepts `X-Furat-Signature` and `X-Hub-Signature-256` using HMAC SHA-256 until Furat confirms the exact header.
- The plugin uses search-before-create for customers and id-based update/create for items, invoices, transactions, and refunds.
- The transaction sync path depends on an invoice payment id when available and falls back to the invoice id if needed.

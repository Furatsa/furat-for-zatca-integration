# Configuration

## API

The documented Furat base URL shape is:

`https://{domain}.furat.sa/api/invoicing/v1`

The plugin appends documented paths such as `/app/invoices` and authenticates with:

`Authorization: Bearer {token}`

## Sync Mode

- `Manual`: sync jobs are queued from admin buttons or tools.
- `Automatic`: customer and product updates also enqueue sync jobs.

Invoice and payment sync depend on order lifecycle events and enabled sync flags.

## Webhooks

Endpoint:

`/wp-json/furafoza/v1/webhook`

The plugin checks HMAC SHA-256 signatures in `X-Furat-Signature` or `X-Hub-Signature-256` using the configured webhook secret.

Supported events:

- `invoice.updated`
- `payment.created`
- `payment.failed`
- `customer.updated`


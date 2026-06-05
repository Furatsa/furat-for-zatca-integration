# Developer Hooks

## Filters

### `furafoza_api_base_url`

Modify the configured API base URL.

### `furafoza_api_headers`

Modify outgoing Furat API headers.

Arguments: headers, path, method.

### `furafoza_customer_payload`

Modify customer payload before it is sent.

### `furafoza_item_payload`

Modify item payload before it is sent.

### `furafoza_invoice_payload`

Modify invoice payload before it is sent.

### `furafoza_payment_payload`

Modify payment transaction payload before it is sent.

### `furafoza_refund_payload`

Modify refund payload before it is sent.

### `furafoza_retry_delay`

Modify retry delay in seconds.

### `furafoza_should_sync_order`

Allow or block invoice sync for an order.

## Actions

### `furafoza_webhook_received`

Runs after a verified webhook is received and before it is queued.

### `furafoza_after_invoice_sync`

Runs after a successful invoice sync.


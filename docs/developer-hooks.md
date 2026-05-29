# Developer Hooks

## Filters

### `furat_wc_api_base_url`

Modify the configured API base URL.

### `furat_wc_api_headers`

Modify outgoing Furat API headers.

Arguments: headers, path, method.

### `furat_wc_customer_payload`

Modify customer payload before it is sent.

### `furat_wc_item_payload`

Modify item payload before it is sent.

### `furat_wc_invoice_payload`

Modify invoice payload before it is sent.

### `furat_wc_payment_payload`

Modify payment transaction payload before it is sent.

### `furat_wc_refund_payload`

Modify refund payload before it is sent.

### `furat_wc_retry_delay`

Modify retry delay in seconds.

### `furat_wc_should_sync_order`

Allow or block invoice sync for an order.

## Actions

### `furat_wc_webhook_received`

Runs after a verified webhook is received and before it is queued.

### `furat_wc_after_invoice_sync`

Runs after a successful invoice sync.


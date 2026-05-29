# QA Checklist

- Save Furat settings and reload the page.
- Run Test Connection with valid and invalid credentials.
- Create a customer and confirm a customer sync action is queued in automatic mode.
- Create a simple product and confirm an item sync action is queued.
- Create a variable product and confirm variation sync can be queued.
- Create an order and change status to `processing`.
- Confirm one invoice sync job is queued, not duplicates.
- Mark the order paid and confirm a payment sync job is queued.
- Create a refund and confirm refund sync is queued.
- Send a webhook with a valid signature and confirm it returns `202`.
- Send a webhook with an invalid signature and confirm it returns `401`.
- Force an API failure and confirm retry scheduling.
- Enable HPOS and confirm order meta still reads/writes through WooCommerce.
- Place an order through Checkout Blocks and confirm checkout is not interrupted.


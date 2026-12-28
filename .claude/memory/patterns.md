# Code Patterns

Recurring code patterns found during development.

## Naming
—

## Architecture
- Anything for RabbitMQ goes through `EnqueueService::enqueue()` inside the transaction, never `dispatch()` or `event()`.

## Error Handling
—

## Last Updated
2026-12-28 — queue-messages-outbox

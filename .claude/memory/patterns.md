# Code Patterns

Recurring code patterns found during development.

## Naming
—

## Architecture
- Anything for RabbitMQ goes through `EnqueueService::enqueue()` inside the transaction, never `dispatch()` or `event()`.
- The owner is a condition of the query: `->where('owner_id', $userId)->findOrFail($id)`, not a separate check after loading.
- After a repository has changed the password by id, the controller calls `Auth::setUser($user)`, otherwise `AuthenticateSession` ends the current session.

## Error Handling
—

## Last Updated
2026-12-30 — rules-fix

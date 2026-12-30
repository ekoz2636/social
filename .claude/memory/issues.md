# Known Issues

Recurring problems found during review.

| Date | Issue | Frequency | Resolution |
|------|-------|-----------|------------|
| 2026-12-28 | A bulk operation accepts a list of ids but checks the owner only for the rows it found (`messages/delete`) | 1 | Only ids that passed the check go into the UPDATE and the index job; the `owner_id`, `dialog_id`, `deleted_at IS NULL` conditions are repeated in the query |
| 2026-12-28 | `(int)` cast of a request field instead of a FormRequest: `"12abc"` is accepted as 12 (`dialogs/delete`, `dialogs/restore`) | 1 | FormRequest with `required`, `integer`; garbage gives 422 |
| 2026-12-28 | A password field is missing from `$except` in `TrimStrings` (`new_password`) | 1 | Add every new password field to `$except` |
| 2026-12-28 | An event re-reads the "latest" row from the database instead of the one created in the request (`MessageSent`) | 1 | Pass the created model to the event as an argument |
| 2026-12-28 | Two `dialogs` rows are updated in a different order by the two partners → deadlock when they send to each other at the same time | 1 | One `SELECT … ORDER BY id FOR UPDATE` for both rows at the start of the transaction |
| 2026-12-30 | `messages/delete` recalculated `updated_at` of the dialog without a lock: a message sent at the same moment lost its time and the dialog moved down the list | 1 | `DeleteService` locks its own dialog with `lockForUpdate()` before the rows of `messages` |
| 2026-12-30 | A foreign object answered 403 and a missing one 404: the response revealed that the object exists | 1 | `owner_id` in the query with `findOrFail()`, 404 in both cases |
| 2026-12-30 | The Audit workflow is red: `composer.lock` pins versions with new advisories | 1 | `composer update` of only the named packages; after an update of `predis` check Redis by hand, no test runs it (cache and sessions use the `array` driver in tests) |

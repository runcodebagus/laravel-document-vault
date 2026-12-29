# Document lifecycle

## Revoke

Revoke changes the document status to `revoked` and immediately blocks reads. The object is retained until a later delete/retention operation.

## Expire

`expireDue()` changes active documents whose `expires_at` has passed to `expired`. It is designed to be called by the consuming application's scheduler or job.

## Delete

Delete is ordered for safety:

```text
mark status deleted
  -> soft delete metadata
  -> delete physical object
```

If physical deletion fails, the document remains unreadable and the exception can be retried. The object is not made available again by a failed cleanup.

## Orphan cleanup

`cleanOrphans()` compares active/non-deleted database records to objects under the package-owned `vault/` prefix. It never scans or deletes files outside that prefix. Deleted document records are not treated as live references, so an object left behind by a failed delete can be cleaned later.

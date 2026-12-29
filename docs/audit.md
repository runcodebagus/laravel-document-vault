# Audit trail

Audit entries are persisted in `document_audits` and are associated with a `SecureDocument`.

MVP events:

```text
stored       / success
downloaded   / success
downloaded   / failure
access_denied/ denied
```

Reserved lifecycle actions are represented by the enum for later stages:

```text
viewed, revoked, expired, deleted
```

Audit metadata is sanitized and must never contain plaintext, ciphertext keys, credentials, or full document content. The recorder stores actor type/id when the actor is an Eloquent model and captures request IP/user-agent when a request is available.

Each entry has an HMAC-SHA256 `entry_hash` chained to the previous entry for the same document. This detects modification or reordering while the derived audit key remains protected. It is not a substitute for an append-only external audit sink.

Denied access logging is best-effort so an audit database failure does not replace the original authorization or readability error. Successful download audit failure causes the operation to fail rather than returning a document without a success record.

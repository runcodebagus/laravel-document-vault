# Production readiness

The package is currently a public beta. Installing it does not by itself make an application compliant or production-safe. The consuming application owns authorization, retention, key custody, infrastructure hardening, monitoring, and incident response.

## Required deployment controls

### Encryption keys

- Keep the master key or key-ring outside source control and outside the document database.
- Prefer an external KMS or secret manager for production key custody.
- Keep old key versions available until every document using them is re-wrapped or retired.
- Back up key material separately from database and object-storage backups.
- Treat loss of every key version as permanent data loss.

### Object storage

- Use a dedicated bucket for vault objects.
- Keep the bucket private and deny anonymous `GetObject` access.
- Use separate credentials with only the permissions required by the application.
- Keep object-storage and application endpoints on a private network where possible.
- Test database and object-storage restore together; either one alone is insufficient.

### Application access

- Define a deny-by-default `download` policy for `SecureDocument`.
- Enforce tenant/owner isolation in the policy.
- Never return raw storage URLs for vault objects.
- Do not log plaintext, encryption keys, wrapped keys, or sensitive metadata.
- Protect audit records from ordinary application-user modification.

### Lifecycle and operations

- Run expiration and orphan cleanup from a monitored scheduler.
- Define a retention policy before enabling hard deletion.
- Alert on repeated storage failures, integrity failures, and unauthorized access attempts.
- Verify that backups, restore procedures, and key recovery are tested periodically.

## Current beta limitations

- Encryption is one-shot and defaults to a 10 MiB plaintext limit.
- External KMS adapters are not bundled.
- OCR, antivirus, redaction, watermarking, approval workflow, and compliance certification are out of scope.
- A security review by the consuming team is still required before handling real identity documents.

## Release gate for v1.0

Do not remove the beta label until the project has an external security review, a supported KMS integration, large-file/streaming encryption, green CI for supported Laravel/PHP versions, and passing integration tests on SQLite, MySQL, PostgreSQL, and S3-compatible storage.

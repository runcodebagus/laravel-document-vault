# Laravel Document Vault

![Public beta](https://img.shields.io/badge/status-public%20beta-orange)

Secure, encrypted, auditable document storage for Laravel applications.

`laravel-document-vault` stores sensitive documents such as identity cards, passports, tax documents, and contracts in private S3-compatible object storage. MinIO is the primary local integration target, but the package uses Laravel Filesystem so other S3-compatible disks can be used too.

This repository is an experimental public beta (`v0.1.0-beta.1`) from Run Code Bagus. It is suitable for evaluation and controlled deployments after an application-specific security review; it is not a compliance certification or a blanket production-readiness claim.

## What it provides

- AES-256-GCM encryption before object storage;
- one random Data Encryption Key (DEK) per document;
- wrapped DEKs with local key rotation support;
- opaque object keys with no original filename or PII;
- Laravel Policy authorization before storage read/decryption;
- checksum and authentication-tag verification;
- database audit trail with HMAC hash-chain entries;
- revoke, expiration, delete, retry-safe cleanup, and orphan cleanup;
- private visibility on every package write;
- MinIO/S3 integration tests.

## MVP limitations

The MVP is intentionally designed for small sensitive documents:

- encryption is one-shot, not streaming;
- maximum plaintext size defaults to 10 MiB;
- the core download service returns plaintext for a framework response adapter;
- external KMS adapters are not bundled;
- OCR, antivirus, redaction, watermarking, and approval workflow are not included.

Do not claim compliance merely by installing this package. Deployment, key management, access policy, retention policy, and operational controls remain application responsibilities.

See [production-readiness.md](docs/production-readiness.md) for the deployment controls and the explicit gate for a future `v1.0.0` release.

## Requirements

- PHP 8.2+;
- Laravel 12 or 13;
- OpenSSL with AES-256-GCM support;
- a configured Laravel filesystem disk;
- SQLite/MySQL/PostgreSQL for document metadata and audits.

The supported compatibility range is Laravel 12 and 13. Laravel 11 is not supported because its security-support period has ended. The CI matrix tests PHP 8.2–8.4 against the matching Laravel/Testbench versions.

## Installation

For a published package:

```bash
composer require runcodebagus/laravel-document-vault
php artisan vendor:publish --tag=document-vault-config
php artisan migrate
```

For local development in this repository:

```bash
composer install
composer test
```

The service provider is registered automatically through Laravel package discovery.

## Configuration

Generate a 32-byte master key and store its base64 value in a secret manager or environment configuration:

```bash
php -r "echo base64_encode(random_bytes(32)), PHP_EOL;"
```

```dotenv
DOCUMENT_VAULT_MASTER_KEY=base64-encoded-32-byte-key
DOCUMENT_VAULT_MAX_PLAINTEXT_BYTES=10485760
```

The master key must never be committed, logged, or stored in the database.

### Key rotation

For local key-ring rotation, configure multiple base64 keys and select the active version:

```dotenv
DOCUMENT_VAULT_KEY_RING='{"v1":"BASE64_OLD_KEY","v2":"BASE64_NEW_KEY"}'
DOCUMENT_VAULT_ACTIVE_KEY_VERSION=v2
```

New documents use `v2`. Existing documents wrapped with `v1` remain readable while `v1` stays in the key ring. Remove an old key only after its documents have been re-wrapped or retired.

For production, implement `DocumentVault\Contracts\KeyProvider` with an external KMS or secret-management system instead of relying on local environment keys.

## MinIO/S3 disk configuration

Add a private S3-compatible disk to the consuming Laravel application's `config/filesystems.php`:

```php
'minio' => [
    'driver' => 's3',
    'key' => env('MINIO_ACCESS_KEY'),
    'secret' => env('MINIO_SECRET_KEY'),
    'region' => env('MINIO_REGION', 'us-east-1'),
    'bucket' => env('MINIO_BUCKET'),
    'endpoint' => env('MINIO_ENDPOINT', 'http://127.0.0.1:9000'),
    'use_path_style_endpoint' => true,
    'visibility' => 'private',
    'throw' => true,
],
```

The package forces private visibility on its writes, but the bucket policy must also remain private. `MINIO_ENDPOINT` must be reachable by the Laravel application. A browser-facing URL, CDN URL, or public endpoint is a separate deployment concern.

## Basic usage

The core API is service-based. It does not expose raw object URLs.

### Upload

```php
use DocumentVault\DocumentVault;

$document = app(DocumentVault::class)->store(
    plaintext: $uploadedFile->get(),
    type: 'identity_card',
    disk: 'minio',
    tenantId: (string) $tenant->id,
    owner: $user,
    mimeType: $uploadedFile->getMimeType(),
    expiresAt: now()->addYear(),
    actor: $user,
);
```

The upload flow is:

```text
plaintext
  -> generate document UUID and random DEK
  -> AES-256-GCM encrypt
  -> wrap DEK
  -> write private ciphertext object
  -> persist metadata and audit entry
```

### Download

```php
use DocumentVault\DocumentVault;

$plaintext = app(DocumentVault::class)->download(
    document: $document,
    actor: $reviewer,
);
```

Before reading storage, the service checks document status/expiration and calls the Laravel `download` policy ability. It then verifies the ciphertext checksum, unwraps the DEK, verifies the GCM tag, and returns plaintext.

For an HTTP response, create a framework adapter in the consuming application. Do not expose the object storage URL directly.

### Policy

Register a normal Laravel policy for `SecureDocument`:

```php
public function download(User $user, SecureDocument $document): bool
{
    return $document->tenant_id === $user->tenant_id
        && $user->can('review-sensitive-documents');
}
```

Authorization is deny-by-default when the policy denies access. See [docs/authorization.md](docs/authorization.md).

### Lifecycle

```php
use DocumentVault\DocumentVault;

$lifecycle = app(DocumentVault::class);

$lifecycle->revoke($document, actor: $admin, reason: 'verification_failed');
$lifecycle->expireDue();
$lifecycle->delete($document, actor: $admin, reason: 'retention_complete');
$lifecycle->cleanOrphans('minio');
```

Schedule `expireDue()` and `cleanOrphans()` from the consuming application's scheduler or queue. Deleted documents are made unreadable before physical object deletion, so a storage failure can be retried without reopening access.

## Audit trail

Audit records are stored in `document_audits` for stored documents, successful downloads, denied access, failed integrity checks, revocations, expirations, and deletions.

Each entry includes action/result, document and tenant IDs, actor type/ID where available, request IP/user-agent where available, and an HMAC `entry_hash` chained to the previous audit entry for that document. This detects tampering while the audit key remains protected; it is not a substitute for an external append-only audit sink.

See [docs/audit.md](docs/audit.md).

## Local MinIO integration test

The default test suite uses fake storage and does not require Docker. The real integration test is opt-in.

```bash
docker compose -f docker-compose.minio.yml up -d
curl http://127.0.0.1:9000/minio/health/live
composer test:minio
```

The test performs a real encrypted upload, reads ciphertext from MinIO, decrypts it through the package, and deletes the object. It uses only dummy fixture content.

See [docs/minio-integration.md](docs/minio-integration.md).

## Quality checks

```bash
composer test
composer analyse
composer format
composer validate --no-check-publish
```

`composer test` intentionally skips the real MinIO test unless `DOCUMENT_VAULT_RUN_MINIO_TESTS=1` is set. A skipped integration test is not evidence that MinIO passed.

## Security notes

- Never commit credentials, master keys, audit keys, or real identity documents.
- Never log plaintext, DEKs, wrapped key material, or provider credentials.
- Keep the object bucket private at the policy level.
- Keep old key-ring versions only as long as needed for decryption/rotation.
- Report vulnerabilities privately according to [SECURITY.md](SECURITY.md).

## Project status

This repository is pre-v0.1. The core MVP is implemented and covered by unit/feature tests. MinIO integration is available as an opt-in test. Streaming encryption and external KMS adapters are planned extensions, not capabilities of the current MVP.

The full scope and implementation rules are documented in [flow.md](flow.md).

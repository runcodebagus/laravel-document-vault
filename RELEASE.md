# Public beta release checklist

## Required repository values

Before publishing, replace these values with the real project identity:

- Composer package name: `runcodebagus/laravel-document-vault`;
- GitHub repository: `https://github.com/runcodebagus/laravel-document-vault`;
- maintainer/author: `Run Code Bagus`;
- private security contact: `team@runcodebagus.com`;
- Packagist package name: `runcodebagus/laravel-document-vault`;
- release tag and release notes.

Do not change the package identity without updating Composer metadata, README links, SECURITY.md, and release automation together.

## Pre-release checks

```bash
composer install
composer format
composer test
composer analyse
composer audit
composer validate --no-check-publish
docker compose -f docker-compose.minio.yml up -d
composer test:minio
docker compose -f docker-compose.minio.yml down -v
```

Also verify:

- no credentials, PII, or real documents are committed;
- the CI matrix is green for supported Laravel/PHP versions;
- the MinIO CI job is green;
- README examples match the public `DocumentVault` API;
- migrations work on supported databases;
- `CHANGELOG.md` contains the release notes;
- the Git tag is signed if the project signing policy requires it.

## Suggested first tag

```text
v0.1.0-beta.1
```

The release must be labeled experimental/public beta. Do not claim production readiness, regulatory compliance, streaming encryption, or built-in external KMS support.

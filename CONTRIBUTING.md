# Contributing

## Before opening a pull request

Run:

```bash
composer format
composer test
composer analyse
composer validate --no-check-publish
```

For storage changes, also run the opt-in MinIO integration test:

```bash
docker compose -f docker-compose.minio.yml up -d
composer test:minio
```

Never include credentials, real identity documents, plaintext fixtures, or encryption keys in a pull request. Changes to encryption formats, public APIs, migrations, or security behavior require documentation and regression tests.

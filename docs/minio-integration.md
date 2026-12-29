# MinIO integration test

The default test suite uses `Storage::fake()` and does not require Docker. The real MinIO test is opt-in because it needs a running Docker daemon and the Flysystem S3 adapter.

## Install the adapter

```bash
composer require --dev league/flysystem-aws-s3-v3
```

## Start MinIO

```bash
docker compose -f docker-compose.minio.yml up -d
```

The compose file uses the Chainguard MinIO container and exposes:

- S3 API: `http://127.0.0.1:9000`;
- console: `http://127.0.0.1:9001`;
- bucket: `document-vault-test` (created by the test);
- credentials: `minioadmin` / `minioadmin`.

## Run the test

```bash
composer test:minio
```

The test performs a real encrypted upload, reads the ciphertext from MinIO, decrypts it through the package, and deletes the object. It creates the test bucket through the AWS S3 API and never uses real identity data.

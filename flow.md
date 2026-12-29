# Laravel Document Vault

## 1. Project brief

`laravel-document-vault` adalah package Laravel untuk menyimpan dokumen sensitif secara aman di object storage S3-compatible, dengan MinIO sebagai backend pertama.

Use case utama adalah dokumen identitas seperti KTP, tetapi desainnya harus tetap generik untuk passport, NPWP, kontrak, dan dokumen sensitif lain.

Package ini bukan sekadar adapter MinIO. Package ini adalah security layer di atas Laravel Filesystem:

```text
Application
    -> Document Vault API
        -> authorization + audit + lifecycle
        -> application-level encryption
            -> Laravel Filesystem / MinIO / S3-compatible storage
```

## 2. Product statement

> Store, authorize, audit, and expire sensitive documents in Laravel without exposing plaintext files or public object URLs.

## 3. Primary goals

### G1 — Secure storage

- Plaintext file tidak boleh disimpan di object storage.
- Object storage harus private.
- Nama file asli dan path yang mudah ditebak tidak boleh dipakai sebagai object key.
- File harus dienkripsi sebelum dikirim ke storage.
- Integrity file harus diverifikasi saat dekripsi.

### G2 — Controlled access

- Semua akses baca harus melewati authorization Laravel.
- Package tidak boleh mengandalkan URL publik MinIO.
- Download harus dapat diserahkan ke response adapter tanpa membuka URL object storage; MVP mengembalikan plaintext untuk payload kecil.
- Akses dapat ditolak setelah dokumen expired atau revoked.

### G3 — Auditability

- Upload, view, download, failed access, revoke, dan delete harus tercatat.
- Audit record minimal menyimpan actor, document, action, waktu, IP jika tersedia, user-agent jika tersedia, dan hasil akses.
- Audit event harus dibuat setelah operasi berhasil dan event failure harus dibuat untuk akses yang ditolak.

### G4 — Laravel-native developer experience

- API menggunakan model, policy, service, event, job, dan config Laravel.
- Backend storage memakai filesystem Laravel, bukan client MinIO custom sebagai satu-satunya pilihan.
- Instalasi dan penggunaan harus dapat dipahami dari README tanpa membaca source code.

### G5 — Extensible open source base

- MinIO adalah backend utama untuk MVP, tetapi kontrak package tidak boleh bergantung pada MinIO.
- Encryption key provider, authorization resolver, audit sink, dan storage disk harus dapat diganti.
- Fitur lanjutan harus ditambahkan lewat extension point, bukan dengan mengubah API inti secara breaking.

## 4. Non-goals

Fitur berikut sengaja tidak masuk MVP:

- OCR KTP atau ekstraksi NIK.
- Face recognition, liveness, atau identity verification.
- Antivirus scanning.
- Dashboard admin.
- Workflow approval/review.
- Watermarking dan redaction image.
- End-to-end encryption dari browser/client.
- Compliance certification atau klaim otomatis patuh terhadap regulasi tertentu.
- Menjadi pengganti Spatie Media Library.
- Mengelola user, policy, atau cluster MinIO.

Fitur tersebut boleh menjadi package/plugin terpisah setelah core vault stabil.

## 5. Scope keputusan MVP

### Termasuk

- Laravel 12 atau 13 selama major version tersebut masih menerima security fixes.
- PHP version mengikuti Laravel minimum yang dipilih.
- Storage driver `s3` melalui Laravel Filesystem.
- MinIO compatibility dengan `endpoint` dan `use_path_style_endpoint`.
- AES-256-GCM untuk authenticated encryption.
- Satu encryption key per document object.
- Metadata document disimpan di database.
- Opaque UUID untuk document identifier dan random object key.
- Policy-based access.
- One-shot upload dan download untuk payload kecil pada MVP; streaming ditunda sampai format authenticated chunk/secretstream dikunci.
- Audit log database.
- Soft revoke dan hard delete operation.
- Retention/expiration dasar.

### Tidak termasuk

- Menyimpan encryption key plaintext di tabel document.
- Menggunakan `APP_KEY` langsung sebagai key file tanpa key wrapping.
- Mengembalikan URL storage mentah ke client.
- Menggunakan nama file asli sebagai object key.
- Menyediakan default public visibility.
- Menyimpan file hasil dekripsi ke disk lokal tanpa opsi cleanup yang aman.

## 6. Security model

### 6.1 Protected assets

- Plaintext content dokumen.
- Encryption key dokumen.
- Metadata sensitif seperti original filename, MIME type, dan classification.
- Audit history.
- Object path dan bucket structure.

### 6.2 Threats in scope

- Bucket atau object storage dapat dibaca oleh pihak yang memperoleh credential storage.
- Database metadata bocor.
- Object key ditebak atau di-enumerate.
- User yang sudah login mencoba membaca document milik tenant/user lain.
- Download link dipakai setelah masa berlaku.
- File ciphertext dimodifikasi.
- File plaintext tertinggal di temporary directory.
- Log aplikasi tidak sengaja mencetak credential atau plaintext.

### 6.3 Threats out of scope for MVP

- Server host telah diambil alih dengan akses root.
- PHP runtime atau OpenSSL telah dikompromikan.
- Credential encryption master key sudah bocor.
- Client browser telah dikompromikan.
- DDoS dan availability attack.

### 6.4 Security principles

1. Default deny.
2. Private by default.
3. Encrypt before storage.
4. Never expose provider URL directly.
5. Least privilege.
6. Do not log secrets or plaintext.
7. Fail closed when authorization, key resolution, or integrity verification fails.

## 7. Encryption design

### 7.1 Envelope encryption

Setiap document memiliki Data Encryption Key (DEK) acak. DEK dipakai untuk mengenkripsi content menggunakan AES-256-GCM.

DEK tidak disimpan plaintext. DEK dibungkus oleh master key melalui `KeyProvider`.

```text
random DEK
    -> AES-256-GCM encrypt document
    -> KeyProvider wraps DEK
        -> wrapped DEK stored in database
```

Metadata minimal encryption:

- cipher: `aes-256-gcm`;
- nonce/IV;
- authentication tag;
- wrapped DEK;
- key version;
- plaintext size;
- ciphertext checksum;
- encryption format version.

### 7.2 KeyProvider contract

Core package harus memiliki interface, bukan hard-code satu key source:

```php
interface KeyProvider
{
    public function wrap(string $dataKey): WrappedKey;

    public function unwrap(WrappedKey $wrappedKey): string;
}
```

MVP boleh menyediakan `LocalKeyProvider` dengan key dari config/env untuk development. Dokumentasi harus menjelaskan bahwa production sebaiknya memakai external KMS/secret manager atau key management yang setara.

### 7.3 Key rules

- Master key tidak boleh disimpan di database.
- Master key tidak boleh di-commit.
- Key version harus disimpan agar rotation dapat dilakukan.
- Local key-ring rotation harus dapat membaca key lama dan memakai key aktif untuk dokumen baru.
- Decryption harus gagal jika authentication tag tidak valid.
- Key material tidak boleh dimasukkan ke exception message, log, event payload, atau response.

### 7.4 File format

Gunakan format binary versioned agar format dapat berevolusi:

```text
magic bytes
format version
key version
nonce length + nonce
auth tag length + auth tag
ciphertext
```

Implementasi detail format harus memiliki unit test dan dokumentasi kompatibilitas. Jangan menggunakan format ad-hoc tanpa version marker.

## 8. Storage design

Package menggunakan Laravel Filesystem sebagai abstraction.

Object key harus opaque:

```text
vault/{random_hex_id}/payload.bin
```

Aturan object key:

- tidak mengandung original filename;
- tidak mengandung NIK atau data PII;
- memakai UUID/ULID acak;
- tidak dapat ditebak dari sequential database ID;
- payload selalu memiliki extension internal, misalnya `.bin` atau `.enc`.

Object storage configuration wajib mendukung:

```php
'visibility' => 'private',
'throw' => true,
```

Untuk MinIO, endpoint internal server dan URL yang dapat diakses browser harus dipisahkan. Package tidak boleh mengasumsikan bahwa endpoint storage dapat diakses langsung oleh browser.

## 9. Core domain model

### Document

Representasi dokumen yang dikontrol package.

Suggested fields:

```text
id                  UUID/ULID
tenant_id           nullable UUID/ULID
owner_type         nullable morph
owner_id           nullable
type                string, contoh: identity_card
status              enum: active, expired, revoked, deleted
disk                string
object_key          string
original_name_enc   encrypted metadata atau protected metadata
mime_type           string
size                bigint
checksum            string
encryption_version  string
key_version         string
wrapped_key         text/binary
expires_at          nullable datetime
created_at          datetime
updated_at          datetime
deleted_at          nullable datetime
```

Nama kolom dapat berubah saat implementasi setelah mempertimbangkan database portability. Jangan menyimpan metadata sensitif dalam bentuk plaintext jika tidak diperlukan untuk operasi.

### AuditEntry

Suggested fields:

```text
id
tenant_id
document_id
actor_type
actor_id
action
result
reason
ip_address
user_agent
metadata_json
created_at
```

Audit metadata harus dibatasi agar tidak menyimpan file content, credential, raw key, atau data sensitif yang tidak diperlukan.

## 10. Primary flows

### 10.1 Upload

```text
Caller
  -> validate file and document type
  -> authorize create/upload
  -> generate document UUID
  -> generate random DEK
  -> encrypt file with AES-256-GCM one-shot
  -> wrap DEK using KeyProvider
  -> write ciphertext to private disk
  -> persist metadata in transaction
  -> emit DocumentStored
  -> write audit success
```

Jika database persistence gagal setelah object berhasil ditulis, package harus menjalankan cleanup atau mencatat orphan object untuk cleanup job. Jangan meninggalkan object tanpa metadata tanpa strategi recovery.

### 10.2 Download

```text
Caller
  -> resolve document by opaque ID
  -> check status and expiration
  -> authorize view/download
  -> write audit denied if rejected
  -> read ciphertext payload
  -> unwrap DEK
  -> decrypt and verify authentication tag
  -> return plaintext to a framework response adapter
  -> write audit success
```

Download tidak boleh:

- mengubah visibility object menjadi public;
- mengembalikan raw object key;
- membuat plaintext temporary file secara default;
- melakukan dekripsi sebelum authorization.

### 10.3 Revoke

```text
Caller
  -> authorize revoke
  -> mark document revoked
  -> deny future read access
  -> write audit entry
```

Revoke pada MVP tidak harus langsung menghapus object. Revoke berarti akses aplikasi dihentikan. Penghapusan fisik mengikuti delete/retention policy.

### 10.4 Delete

```text
Caller/job
  -> authorize delete or retention job
  -> delete object from disk
  -> mark database record deleted
  -> write audit entry
```

Jika object delete gagal, record tidak boleh seolah-olah sudah berhasil dihapus. Error harus dapat diretry dan masuk ke observability/log yang aman.

### 10.5 Expiration

Scheduled job mencari dokumen dengan `expires_at <= now()`:

```text
active -> expired
```

Dokumen expired tidak dapat di-download. Penghapusan fisik dapat dikonfigurasi sebagai langkah terpisah.

## 11. Public API target

API awal harus kecil. Jangan mengekspos detail encryption atau provider kepada pengguna package.

```php
$document = DocumentVault::store(
    file: $request->file('document'),
    type: 'identity_card',
    owner: $user,
    tenant: $tenant,
    expiresAt: now()->addYear(),
);

$plaintext = DocumentVault::download($document, actor: $actor);

DocumentVault::revoke($document, reason: 'superseded');

DocumentVault::delete($document);
```

HTTP response/stream adapter belum menjadi bagian core API MVP. Core service mengembalikan plaintext hanya untuk payload yang lolos batas ukuran.

## 12. Authorization contract

Package tidak boleh mengasumsikan struktur user atau role tertentu.

Minimal contract/action:

- `create`;
- `view`;
- `download`;
- `revoke`;
- `delete`.

Integrasi awal menggunakan Laravel Policy. Tenant isolation harus bisa dilakukan melalui policy atau resolver yang dapat dikonfigurasi.

Package harus menyediakan default deny ketika tidak ada policy/resolver yang dapat memutuskan akses.

## 13. Events

Events yang disiapkan:

- `DocumentStored`;
- `DocumentViewed`;
- `DocumentDownloaded`;
- `DocumentAccessDenied`;
- `DocumentRevoked`;
- `DocumentExpired`;
- `DocumentDeleted`.

Event payload tidak boleh membawa plaintext, raw encryption key, atau seluruh isi metadata sensitif. Gunakan document ID dan informasi non-secret yang memang dibutuhkan listener.

## 14. Error behavior

Semua storage operation harus menggunakan mode fail-fast (`throw=true` atau equivalent).

Exception domain yang disiapkan:

- `DocumentNotFound`;
- `DocumentExpired`;
- `DocumentRevoked`;
- `UnauthorizedDocumentAccess`;
- `EncryptionFailed`;
- `IntegrityCheckFailed`;
- `KeyResolutionFailed`;
- `StorageOperationFailed`.

Pesan exception untuk user tidak boleh membocorkan object key, bucket detail, key version yang sensitif, atau informasi apakah document milik tenant lain benar-benar ada.

## 15. Testing requirements

### Unit tests

- encryption/decryption round trip;
- wrong key fails;
- modified ciphertext fails;
- modified auth tag fails;
- key wrapping/unwrapping;
- expired/revoked status;
- opaque object key generation;
- metadata does not contain plaintext key;
- invalid configuration fails early.

### Feature tests

- upload menghasilkan ciphertext di fake/private disk;
- plaintext tidak muncul di object storage;
- authorized user dapat download;
- unauthorized user ditolak;
- tenant A tidak dapat membaca tenant B;
- revoked document tidak dapat dibaca;
- expired document tidak dapat dibaca;
- audit success dan audit denied tercatat;
- audit entry memiliki hash-chain yang dapat diverifikasi;
- storage failure tidak menghasilkan record active yang invalid;
- orphan object dapat ditemukan atau dibersihkan.

### Security regression tests

- object key tidak memakai original filename;
- response tidak mengandung raw storage URL;
- logs/event payload tidak mengandung key atau plaintext;
- path traversal tidak mungkin melalui input user;
- document ID enumeration tidak mengungkap keberadaan dokumen tenant lain.

## 16. Documentation requirements

README minimal harus berisi:

- problem statement;
- threat model singkat;
- installation;
- MinIO setup;
- S3-compatible setup;
- basic upload/download;
- policy integration;
- key configuration;
- production key management warning;
- retention behavior;
- backup/restore caveat;
- security disclosure process;
- non-goals.

Website/demo harus menggunakan data dummy, bukan KTP atau PII asli.

## 17. Repository structure target

```text
src/
  Contracts/
  Encryption/
  Exceptions/
  Events/
  Models/
  Policies/
  Services/
  Support/
config/
database/
  migrations/
tests/
  Unit/
  Feature/
  Security/
docs/
  threat-model.md
  encryption-format.md
  storage.md
README.md
SECURITY.md
CHANGELOG.md
```

## 17.1 Implementation order lock

Implementasi harus mengikuti urutan berikut dan tidak boleh melompat ke fitur berikutnya sebelum exit criteria tahap aktif terpenuhi:

```text
M0 design lock
  -> M1 package bootstrap
  -> M2 domain schema
  -> M3 encryption module
  -> M4 filesystem storage
  -> M5 upload flow
  -> M6 authorization and download
  -> M7 audit trail
  -> M8 lifecycle and cleanup
  -> M9 MinIO integration tests
  -> M10 security review and v0.1 release
```

### Current implementation stage

Stage aktif: **M10 — security review and v0.1 release**.

Stage M1 menghasilkan:

- package Composer yang valid;
- Laravel service provider dan package discovery;
- test harness dengan Orchestra Testbench;
- test bootstrap sederhana;
- baseline static analysis/formatting jika sudah dikonfigurasi.

Stage M1 tidak boleh mengimplementasikan upload, download, encryption, model dokumen, migration, atau integrasi MinIO.

Stage M2 selesai secara implementasi dan test runtime. M3 selesai: encryption format MVP sudah dikunci dan primitive encryption/key wrapping sudah dites. M4 selesai: filesystem storage layer dan opaque object keys sudah dites. M5 selesai: encrypted upload sudah menggabungkan encryption, key wrapping, storage, dan database persistence. M6 selesai: download hanya dapat berjalan setelah readability check dan Laravel authorization, lalu checksum diverifikasi sebelum key unwrap/decrypt. M7 selesai: upload, successful download, denied access, dan failed integrity download tercatat di database audit. M8 selesai: revoke, expiration, delete, retry-safe deletion, dan orphan cleanup sudah dites. M9 selesai: integration test MinIO nyata sudah lulus.

M9 implementation scaffold tersedia melalui `docker-compose.minio.yml`, `tests/Integration/MinioIntegrationTest.php`, dan `composer test:minio`. Runtime verification sekarang selesai: MinIO nyata reachable dan integration test lulus dengan `1 test, 4 assertions`.

### Stage exit criteria

M1 dianggap selesai jika:

- `composer validate` berhasil;
- dependency dapat di-install;
- package dapat di-load oleh aplikasi Laravel/Testbench;
- test bootstrap berhasil;
- struktur repository sesuai target;
- tidak ada credential, PII, atau sample dokumen sensitif di repository.

### Technical decision gate

M3 dikunci menggunakan **AES-256-GCM one-shot untuk payload kecil**. Ini sesuai dengan target awal seperti KTP dan dokumen identitas, tetapi bukan streaming encryption. Package tidak boleh mengklaim mendukung file besar atau streaming sampai format chunking atau `libsodium secretstream` memiliki design note dan test keamanan tersendiri.

Detail format dan batasan keputusan ini dicatat di `docs/encryption-format.md`.

## 18. Milestones

### M0 — Design lock

- final package name;
- supported Laravel/PHP versions;
- encryption format;
- database schema;
- public API;
- threat model.

### M1 — Encrypted storage core

- config;
- migrations;
- document model;
- KeyProvider;
- AES-256-GCM one-shot encryption for small payloads;
- private filesystem storage;
- upload and download service.

### M2 — Authorization and audit

- policy integration;
- deny-by-default;
- audit model;
- success/denied events;
- tenant isolation hook.

### M3 — Lifecycle

- revoke;
- expiration;
- retention job;
- delete and retry behavior;
- orphan cleanup strategy.

### M4 — Quality and release

- security regression tests;
- static analysis;
- formatting;
- CI;
- documentation;
- Docker MinIO integration test;
- first tagged release.

## 19. Definition of done for v0.1

v0.1 dianggap selesai jika:

- pengguna dapat menyimpan file ke MinIO melalui API package;
- object di MinIO tidak berisi plaintext;
- file dapat di-download kembali oleh actor yang authorized;
- actor unauthorized, tenant berbeda, revoked, dan expired tidak dapat membaca file;
- setiap akses penting tercatat di audit log;
- key file tidak tersimpan plaintext di database;
- error storage/encryption fail closed;
- test suite membuktikan semua behavior security utama;
- README dapat dipakai developer lain untuk menjalankan demo lokal;
- tidak ada klaim compliance yang tidak dapat dibuktikan.

## 20. Rules untuk implementasi berikutnya

1. Jika fitur tidak memperkuat secure document storage, jangan masukkan ke MVP.
2. Jangan menambah fitur hanya karena mudah dibuat jika tidak ada use case security yang jelas.
3. Jangan mengubah API publik tanpa memperbarui dokumen dan test.
4. Jangan menyimpan secret, plaintext, atau PII contoh di repository.
5. Semua operasi baca harus melewati authorization sebelum decryption.
6. Semua error security harus fail closed.
7. Semua perubahan encryption format harus versioned.
8. Semua perubahan storage harus tetap kompatibel dengan Laravel Filesystem.
9. MinIO adalah target integrasi, bukan coupling utama domain.
10. Jika ragu antara fitur luas dan core yang aman, pilih core yang aman.

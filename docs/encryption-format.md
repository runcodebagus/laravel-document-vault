# Encryption format — MVP

## Decision

MVP menggunakan AES-256-GCM melalui PHP OpenSSL untuk mengenkripsi payload kecil sebagai satu ciphertext.

Alasan:

- KTP dan dokumen identitas umumnya kecil;
- AES-256-GCM menyediakan confidentiality dan authentication tag;
- formatnya dapat diuji secara deterministik terhadap tampering;
- implementasi one-shot lebih mudah diaudit daripada memaksakan streaming GCM.

## Explicit limitation

MVP tidak mendukung streaming encryption. `Encryptor` menerima `string`, bukan resource stream.

MVP upload dibatasi oleh `DOCUMENT_VAULT_MAX_PLAINTEXT_BYTES`, dengan default 10 MiB, agar one-shot encryption tidak menerima payload tanpa batas.

Jangan menambahkan `streamEncrypt()` dengan cara mengenkripsi setiap chunk memakai nonce/tag yang sama. Untuk file besar, desain berikutnya harus memilih salah satu:

- authenticated chunked format dengan nonce unik dan metadata ter-versioning; atau
- `sodium_crypto_secretstream_xchacha20poly1305_*`.

## Payload parameters

```text
cipher: aes-256-gcm
key: 32 random bytes
nonce: 12 random bytes per encryption
tag: 16 bytes
associated data: caller-provided, never secret
```

Associated data dipakai untuk mengikat ciphertext ke konteks, misalnya document UUID dan format version. Jika associated data berubah, decryption harus gagal.

## Envelope key wrapping

Setiap document mendapatkan Data Encryption Key (DEK) acak 32 byte. DEK dipakai untuk mengenkripsi payload dan tidak boleh disimpan plaintext.

Local MVP `KeyProvider` membungkus DEK dengan master key menggunakan AES-256-GCM yang berbeda konteksnya dari payload:

```text
random DEK
  -> encrypt payload with DEK
  -> wrap DEK with master key
  -> store only wrapped DEK metadata
```

Master key tidak boleh disimpan di database atau repository. Local provider menerima master key dari konfigurasi/secret environment. External KMS provider dapat menggantikan provider ini pada tahap berikutnya.

Local key rotation menggunakan JSON key-ring:

```dotenv
DOCUMENT_VAULT_KEY_RING='{"v1":"BASE64_OLD_KEY","v2":"BASE64_NEW_KEY"}'
DOCUMENT_VAULT_ACTIVE_KEY_VERSION=v2
```

Key aktif dipakai untuk dokumen baru, sedangkan key lama tetap dipakai untuk membuka wrapped DEK lama selama masih ada di ring.

## Versioning

Payload menyimpan:

- `version`;
- `cipher`;
- `nonce`;
- `tag`;
- `ciphertext`.

Wrapped key menyimpan:

- `version`;
- `key_version`;
- `nonce`;
- `tag`;
- `ciphertext`.

Semua byte binary tetap menjadi internal value object. Serialization ke database/object storage dilakukan oleh layer berikutnya, bukan oleh primitive crypto secara implicit.

## Required security behavior

- wrong key harus gagal;
- perubahan ciphertext harus gagal;
- perubahan nonce atau tag harus gagal;
- perubahan associated data harus gagal;
- key dengan ukuran salah harus ditolak;
- error tidak boleh mencetak key atau plaintext.

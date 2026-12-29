<?php

declare(strict_types=1);

return [
    'master_key' => env('DOCUMENT_VAULT_MASTER_KEY'),
    'key_ring' => env('DOCUMENT_VAULT_KEY_RING'),
    'active_key_version' => env('DOCUMENT_VAULT_ACTIVE_KEY_VERSION', 'local-v1'),
    'max_plaintext_bytes' => (int) env('DOCUMENT_VAULT_MAX_PLAINTEXT_BYTES', 10 * 1024 * 1024),
];

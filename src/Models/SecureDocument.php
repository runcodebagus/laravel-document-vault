<?php

declare(strict_types=1);

namespace DocumentVault\Models;

use DocumentVault\Enums\DocumentStatus;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string|null $tenant_id
 * @property string|null $owner_type
 * @property string|null $owner_id
 * @property string $type
 * @property DocumentStatus $status
 * @property string $disk
 * @property string $object_key
 * @property string|null $mime_type
 * @property int|null $size
 * @property string|null $checksum
 * @property string $encryption_version
 * @property string $encryption_nonce
 * @property string $encryption_tag
 * @property string $key_version
 * @property string $wrapped_key
 * @property Carbon|null $expires_at
 * @property Carbon|null $deleted_at
 */
final class SecureDocument extends Model
{
    use HasUuids;
    use SoftDeletes;

    protected $table = 'secure_documents';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $fillable = [
        'tenant_id',
        'owner_type',
        'owner_id',
        'type',
        'status',
        'disk',
        'object_key',
        'original_name_enc',
        'mime_type',
        'size',
        'checksum',
        'encryption_version',
        'encryption_nonce',
        'encryption_tag',
        'key_version',
        'wrapped_key',
        'expires_at',
    ];

    protected function casts(): array
    {
        return [
            'status' => DocumentStatus::class,
            'size' => 'integer',
            'expires_at' => 'datetime',
            'deleted_at' => 'datetime',
        ];
    }

    /** @return MorphTo<Model, $this> */
    public function owner(): MorphTo
    {
        return $this->morphTo();
    }

    /** @return HasMany<DocumentAudit, $this> */
    public function audits(): HasMany
    {
        return $this->hasMany(DocumentAudit::class, 'document_id');
    }

    public function isReadable(?Carbon $at = null): bool
    {
        $at ??= now();

        return $this->status === DocumentStatus::Active
            && ($this->expires_at === null || $this->expires_at->gt($at));
    }
}

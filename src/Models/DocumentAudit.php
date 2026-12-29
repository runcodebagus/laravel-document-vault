<?php

declare(strict_types=1);

namespace DocumentVault\Models;

use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * @property string $id
 * @property string $document_id
 * @property string|null $tenant_id
 * @property string|null $actor_type
 * @property string|null $actor_id
 * @property AuditAction $action
 * @property AuditResult $result
 * @property string|null $reason
 * @property string|null $ip_address
 * @property string|null $user_agent
 * @property array<string, mixed>|null $metadata
 * @property string|null $previous_hash
 * @property string $entry_hash
 * @property Carbon $created_at
 */
final class DocumentAudit extends Model
{
    use HasUuids;

    protected $table = 'document_audits';

    public $incrementing = false;

    protected $keyType = 'string';

    public $timestamps = false;

    protected $fillable = [
        'document_id',
        'tenant_id',
        'actor_type',
        'actor_id',
        'action',
        'result',
        'reason',
        'ip_address',
        'user_agent',
        'metadata',
        'previous_hash',
        'entry_hash',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'action' => AuditAction::class,
            'result' => AuditResult::class,
            'metadata' => 'array',
            'created_at' => 'datetime',
        ];
    }

    /** @return BelongsTo<SecureDocument, $this> */
    public function document(): BelongsTo
    {
        return $this->belongsTo(SecureDocument::class, 'document_id');
    }
}

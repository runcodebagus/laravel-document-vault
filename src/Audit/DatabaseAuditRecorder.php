<?php

declare(strict_types=1);

namespace DocumentVault\Audit;

use DocumentVault\Contracts\AuditRecorder;
use DocumentVault\Enums\AuditAction;
use DocumentVault\Enums\AuditResult;
use DocumentVault\Models\DocumentAudit;
use DocumentVault\Models\SecureDocument;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;

final class DatabaseAuditRecorder implements AuditRecorder
{
    public function __construct(
        private readonly ?Request $request = null,
        private readonly string $auditKey = '',
    ) {
        if (strlen($this->auditKey) !== 32) {
            throw new \InvalidArgumentException('Audit key must be exactly 32 bytes.');
        }
    }

    /** @param array<string, mixed> $metadata */
    public function record(
        SecureDocument $document,
        AuditAction $action,
        AuditResult $result,
        mixed $actor = null,
        ?string $reason = null,
        array $metadata = [],
    ): DocumentAudit {
        $audit = new DocumentAudit([
            'document_id' => $document->getKey(),
            'tenant_id' => $document->tenant_id,
            'action' => $action->value,
            'result' => $result->value,
            'reason' => $reason,
            'ip_address' => $this->request?->ip(),
            'user_agent' => $this->request?->userAgent(),
            'metadata' => $this->sanitizeMetadata($metadata),
        ]);

        if ($actor instanceof Model) {
            $audit->actor_type = $actor->getMorphClass();
            $audit->actor_id = (string) $actor->getKey();
        }

        $audit->previous_hash = DocumentAudit::query()
            ->where('document_id', $document->getKey())
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->value('entry_hash');
        $audit->created_at = Carbon::now();
        $audit->entry_hash = $this->hashEntry($audit);

        $audit->save();

        return $audit;
    }

    /**
     * @param  array<string, mixed>  $metadata
     * @return array<string, mixed>
     */
    private function sanitizeMetadata(array $metadata): array
    {
        unset($metadata['plaintext'], $metadata['content'], $metadata['key'], $metadata['data_key']);

        return $metadata;
    }

    private function hashEntry(DocumentAudit $audit): string
    {
        $canonical = json_encode([
            'document_id' => $audit->document_id,
            'tenant_id' => $audit->tenant_id,
            'actor_type' => $audit->actor_type,
            'actor_id' => $audit->actor_id,
            'action' => $audit->action->value,
            'result' => $audit->result->value,
            'reason' => $audit->reason,
            'ip_address' => $audit->ip_address,
            'user_agent' => $audit->user_agent,
            'metadata' => $audit->metadata,
            'previous_hash' => $audit->previous_hash,
            'created_at' => $audit->created_at->toISOString(),
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);

        return hash_hmac('sha256', $canonical, $this->auditKey);
    }
}

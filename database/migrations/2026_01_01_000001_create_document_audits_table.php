<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_audits', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('document_id');
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('actor_type')->nullable();
            $table->string('actor_id')->nullable();
            $table->string('action', 50);
            $table->string('result', 30);
            $table->string('reason', 500)->nullable();
            $table->ipAddress('ip_address')->nullable();
            $table->text('user_agent')->nullable();
            $table->json('metadata')->nullable();
            $table->string('previous_hash', 64)->nullable();
            $table->string('entry_hash', 64);
            $table->timestamp('created_at')->useCurrent();

            $table->foreign('document_id')
                ->references('id')
                ->on('secure_documents')
                ->cascadeOnDelete();

            $table->index(['document_id', 'created_at']);
            $table->index(['tenant_id', 'created_at']);
            $table->index(['action', 'result']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('document_audits');
    }
};

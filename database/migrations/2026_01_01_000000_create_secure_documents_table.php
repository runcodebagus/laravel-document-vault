<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secure_documents', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->uuid('tenant_id')->nullable()->index();
            $table->string('owner_type')->nullable();
            $table->string('owner_id')->nullable();
            $table->string('type', 100);
            $table->string('status', 20)->default('active')->index();
            $table->string('disk', 100);
            // 768 characters keeps the unique index within MySQL's 3072-byte
            // InnoDB limit when using utf8mb4, while remaining generous for
            // opaque vault keys and future prefixes.
            $table->string('object_key', 768)->unique();
            $table->string('original_name_enc', 2048)->nullable();
            $table->string('mime_type', 255)->nullable();
            $table->unsignedBigInteger('size')->nullable();
            $table->string('checksum', 128)->nullable();
            $table->string('encryption_version', 50);
            $table->string('encryption_nonce', 64);
            $table->string('encryption_tag', 128);
            $table->string('key_version', 100);
            $table->text('wrapped_key');
            $table->timestamp('expires_at')->nullable()->index();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['owner_type', 'owner_id']);
            $table->index(['tenant_id', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('secure_documents');
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('measurement_templates', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'archived_at']);
        });

        Schema::create('measurement_template_versions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('measurement_template_id')->constrained()->cascadeOnDelete();
            $table->unsignedInteger('version');
            $table->string('name', 120);
            $table->string('unit', 2);
            $table->json('fields');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->unique(['measurement_template_id', 'version'], 'measure_template_version_unique');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('measurement_template_versions');
        Schema::dropIfExists('measurement_templates');
    }
};

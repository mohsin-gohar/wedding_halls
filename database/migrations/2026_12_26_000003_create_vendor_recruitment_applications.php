<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_recruitment_applications')) {
            return;
        }

        Schema::create('vendor_recruitment_applications', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->string('name', 100);
            $table->string('business_name', 150);
            $table->string('email', 150)->unique();
            $table->string('phone', 30);
            $table->string('phone_hash', 64)->nullable()->unique();
            $table->string('city', 80)->nullable();
            $table->foreignId('vendor_category_id')->nullable()->constrained('vendor_categories')->nullOnDelete();
            $table->string('category_slug', 80)->nullable();
            $table->text('services')->nullable();
            $table->text('message')->nullable();
            $table->string('website_honeypot', 120)->nullable();
            // PENDING | REVIEWING | ONBOARDING | APPROVED | REJECTED | COMPLETED
            $table->string('status', 30)->default('PENDING')->index();
            $table->json('documents')->nullable();
            $table->json('document_requirements')->nullable();
            $table->json('onboarding_checklist')->nullable();
            $table->integer('profile_completion')->default(0);
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->text('admin_notes')->nullable();
            $table->text('rejection_reason')->nullable();
            $table->foreignUuid('converted_tenant_id')->nullable()->constrained('tenants')->nullOnDelete();
            $table->json('attribution')->nullable();
            $table->json('audit_history')->nullable();
            $table->timestamps();
            $table->index(['status', 'created_at']);
            $table->index('vendor_category_id');
            $table->index('phone');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_recruitment_applications');
    }
};

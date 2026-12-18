<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('service_booking_operation_records')) {
            return;
        }

        Schema::create('service_booking_operation_records', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('service_booking_id')->constrained('service_bookings')->cascadeOnDelete();
            $table->string('category_slug', 80);
            $table->string('record_type', 80);
            $table->string('title', 190);
            $table->string('status', 40)->default('open');
            $table->dateTime('scheduled_at')->nullable();
            $table->foreignId('assigned_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->json('meta')->nullable();
            $table->text('notes')->nullable();
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->index(['tenant_id', 'service_booking_id'], 'sbor_tenant_booking_idx');
            $table->index(['tenant_id', 'category_slug', 'record_type'], 'sbor_tenant_cat_type_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('service_booking_operation_records');
    }
};

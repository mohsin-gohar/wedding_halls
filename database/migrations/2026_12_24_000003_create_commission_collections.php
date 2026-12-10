<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('commission_collections')) {
            return;
        }

        Schema::create('commission_collections', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            // Vendor/tenant from which platform commission cash was received.
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->decimal('amount', 12, 2);
            $table->string('payment_method', 20)->default('CASH'); // CASH only; historical-safe
            $table->string('transaction_reference', 100)->nullable();
            $table->string('status', 20)->default('PENDING'); // PENDING | VERIFIED | REJECTED
            $table->foreignId('recorded_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('verified_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('verified_at')->nullable();
            $table->timestamp('rejected_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignUuid('service_booking_id')->nullable()->constrained('service_bookings')->nullOnDelete();
            $table->text('notes')->nullable();
            $table->timestamps();

            $table->index(['tenant_id', 'status']);
            $table->index(['status', 'verified_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('commission_collections');
    }
};

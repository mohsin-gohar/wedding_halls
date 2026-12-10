<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer vendor favorites (shortlist). One row per customer/vendor pair.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('vendor_favorites')) {
            return;
        }

        Schema::create('vendor_favorites', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('customer_id')->constrained('users')->cascadeOnDelete();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->timestamps();

            // Duplicate prevention at the database boundary.
            $table->unique(['customer_id', 'tenant_id']);
            $table->index('tenant_id');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('vendor_favorites');
    }
};

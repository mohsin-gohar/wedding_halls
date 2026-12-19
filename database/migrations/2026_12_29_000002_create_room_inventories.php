<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('room_inventories', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('property_name', 120);
            $table->string('property_key', 120);
            $table->string('room_number', 60);
            $table->string('room_key', 60);
            $table->string('room_type', 80)->nullable();
            $table->text('notes')->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();

            $table->unique(['tenant_id', 'property_key', 'room_key'], 'room_inventories_identity');
            $table->index(['tenant_id', 'archived_at'], 'room_inventories_status');
        });

        Schema::create('room_stays', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('room_inventory_id')->constrained('room_inventories')->cascadeOnDelete();
            $table->foreignUuid('service_booking_id')->nullable()->constrained('service_bookings')->nullOnDelete();
            $table->string('booking_reference', 30);
            $table->string('property_name', 120);
            $table->string('room_number', 60);
            $table->date('check_in');
            $table->date('check_out');
            $table->timestamp('released_at')->nullable();
            $table->timestamps();

            $table->index(['room_inventory_id', 'released_at', 'check_in', 'check_out'], 'room_stays_occupancy');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('room_stays');
        Schema::dropIfExists('room_inventories');
    }
};

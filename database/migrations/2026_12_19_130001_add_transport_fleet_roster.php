<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('car_fleets', function (Blueprint $table) {
            $table->string('registration_number', 32)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->unique(['tenant_id', 'registration_number'], 'car_fleets_tenant_registration_unique');
        });

        Schema::create('fleet_drivers', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->string('name', 100);
            $table->string('phone', 30)->nullable();
            $table->timestamp('archived_at')->nullable();
            $table->timestamps();
        });

        Schema::create('fleet_dispatches', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignUuid('service_booking_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('car_fleet_id')->nullable()->constrained('car_fleets')->nullOnDelete();
            $table->foreignId('fleet_driver_id')->nullable()->constrained()->nullOnDelete();
            $table->string('booking_reference', 100);
            $table->string('vehicle_label', 140);
            $table->string('driver_name', 100);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'car_fleet_id', 'starts_at'], 'fleet_dispatch_vehicle_period');
            $table->index(['tenant_id', 'fleet_driver_id', 'starts_at'], 'fleet_dispatch_driver_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_dispatches');
        Schema::dropIfExists('fleet_drivers');

        Schema::table('car_fleets', function (Blueprint $table) {
            $table->dropUnique('car_fleets_tenant_registration_unique');
            $table->dropColumn(['registration_number', 'archived_at']);
        });
    }
};

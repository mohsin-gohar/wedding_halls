<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('fleet_maintenance_windows', function (Blueprint $table): void {
            $table->id();
            $table->foreignUuid('tenant_id')->constrained('tenants')->cascadeOnDelete();
            $table->foreignId('car_fleet_id')->nullable()->constrained('car_fleets')->nullOnDelete();
            $table->string('vehicle_label', 140);
            $table->string('reason', 120);
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->timestamp('cancelled_at')->nullable();
            $table->timestamps();
            $table->index(['tenant_id', 'car_fleet_id', 'starts_at'], 'fleet_maintenance_vehicle_period');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('fleet_maintenance_windows');
    }
};

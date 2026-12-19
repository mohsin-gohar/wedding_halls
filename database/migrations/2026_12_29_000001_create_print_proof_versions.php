<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('print_proof_versions', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignId('operation_record_id')->constrained('service_booking_operation_records')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('extension', 4);
            $table->string('original_name', 255);
            $table->unsignedInteger('size_bytes');
            $table->foreignId('uploaded_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('approved_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('approved_at')->nullable();
            $table->timestamps();
            $table->unique(['operation_record_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('print_proof_versions');
    }
};

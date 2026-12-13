<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Worldwide free-launch: vendor staff can now be scoped to a single branch
 * (VendorLocation) of their tenant business. Branch-scoped staff must only
 * see and act on records belonging to their own branch; the tenant boundary
 * is enforced in addition to the branch boundary.
 *
 * The column is nullable so platform admins, customers and legacy staff
 * records remain valid without a branch assignment.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->foreignUuid('vendor_location_id')
                ->nullable()
                ->after('tenant_id')
                ->constrained('vendor_locations')
                ->nullOnDelete();

            $table->index(['tenant_id', 'vendor_location_id']);
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table): void {
            $table->dropForeign(['vendor_location_id']);
            $table->dropIndex(['tenant_id', 'vendor_location_id']);
            $table->dropColumn('vendor_location_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('bookings')) {
            return;
        }

        Schema::table('bookings', function (Blueprint $table): void {
            if (! Schema::hasColumn('bookings', 'commission_rate')) {
                // Percentage snapshot at accepted; e.g. 12.0000 = 12%. Changing
                // future rates never rewrites historical bookings.
                $table->decimal('commission_rate', 8, 4)->default(0);
            }

            if (! Schema::hasColumn('bookings', 'commission_amount')) {
                $table->decimal('commission_amount', 12, 2)->default(0); // snapshot on grand total
            }

            if (! Schema::hasColumn('bookings', 'commission_reversed_amount')) {
                $table->decimal('commission_reversed_amount', 12, 2)->default(0); // proportional refund reversals
            }

            if (! Schema::hasColumn('bookings', 'commission_accrued_at')) {
                $table->timestamp('commission_accrued_at')->nullable();
            }
        });
    }

    public function down(): void
    {
        // Additive commission history is retained; no financial data is destroyed on rollback.
    }
};

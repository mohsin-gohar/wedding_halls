<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Customer multi-function wedding planner.
 *
 * A CustomerWedding is the parent event; each existing CustomerEvent row is a
 * function (Mehndi, Baraat, Walima, Nikkah, …) with its own date, venue,
 * guest count, budget, checklist, vendors and linked bookings. Budget lines
 * track planned vs actual spend per function. Checklist templates can be saved
 * from any function checklist and applied to other functions.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('customer_weddings')) {
            Schema::create('customer_weddings', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();
                $table->string('name', 150);
                $table->date('wedding_date')->nullable();
                $table->string('city', 80)->nullable();
                $table->string('venue_text', 200)->nullable();
                $table->unsignedInteger('guest_count')->nullable();
                $table->decimal('total_budget', 12, 2)->nullable();
                $table->text('notes')->nullable();
                $table->string('status', 20)->default('PLANNING')->index();
                $table->timestamps();
                $table->index(['user_id', 'wedding_date']);
            });
        }

        if (Schema::hasTable('customer_events') && ! Schema::hasColumn('customer_events', 'customer_wedding_id')) {
            Schema::table('customer_events', function (Blueprint $table): void {
                $table->foreignUuid('customer_wedding_id')
                    ->nullable()
                    ->after('user_id')
                    ->constrained('customer_weddings')
                    ->nullOnDelete();
                $table->index(['customer_wedding_id', 'event_date']);
            });
        }

        if (! Schema::hasTable('customer_event_budget_lines')) {
            Schema::create('customer_event_budget_lines', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('customer_event_id')->constrained('customer_events')->cascadeOnDelete();
                $table->string('category', 80)->default('GENERAL');
                $table->string('name', 150);
                $table->decimal('planned_amount', 12, 2)->default(0);
                $table->decimal('actual_amount', 12, 2)->default(0);
                $table->text('notes')->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['customer_event_id', 'category']);
            });
        }

        if (! Schema::hasTable('checklist_templates')) {
            Schema::create('checklist_templates', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
                $table->string('name', 150);
                $table->string('event_type', 40)->nullable();
                $table->text('description')->nullable();
                $table->timestamps();
                $table->unique(['user_id', 'name']);
            });
        }

        if (! Schema::hasTable('checklist_template_items')) {
            Schema::create('checklist_template_items', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('checklist_template_id')->constrained('checklist_templates')->cascadeOnDelete();
                $table->string('title', 200);
                $table->integer('due_offset_days')->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }

        if (! Schema::hasTable('customer_event_comparisons')) {
            Schema::create('customer_event_comparisons', function (Blueprint $table): void {
                $table->uuid('id')->primary();
                $table->foreignUuid('customer_event_id')->constrained('customer_events')->cascadeOnDelete();
                $table->string('name', 150);
                $table->json('tenant_ids');
                $table->timestamps();
                $table->unique(['customer_event_id', 'name']);
            });
        }
    }

    public function down(): void
    {
        Schema::dropIfExists('customer_event_comparisons');
        Schema::dropIfExists('checklist_template_items');
        Schema::dropIfExists('checklist_templates');
        Schema::dropIfExists('customer_event_budget_lines');

        if (Schema::hasTable('customer_events') && Schema::hasColumn('customer_events', 'customer_wedding_id')) {
            Schema::table('customer_events', function (Blueprint $table): void {
                $table->dropForeign(['customer_wedding_id']);
                $table->dropIndex(['customer_wedding_id', 'event_date']);
                $table->dropColumn('customer_wedding_id');
            });
        }

        Schema::dropIfExists('customer_weddings');
    }
};

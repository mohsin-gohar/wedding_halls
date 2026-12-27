<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_tasks', function (Blueprint $table): void {
            // Historical/manual tasks remain unlinked; a display title is not
            // evidence that a task belongs to a particular inquiry.
            $table->foreignUuid('contact_inquiry_id')->nullable()->unique()
                ->constrained('contact_inquiries')->nullOnDelete();
        });
    }

    public function down(): void
    {
        Schema::table('platform_tasks', function (Blueprint $table): void {
            $table->dropForeign(['contact_inquiry_id']);
            $table->dropUnique(['contact_inquiry_id']);
            $table->dropColumn('contact_inquiry_id');
        });
    }
};

<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->string('edit_status', 32)->nullable()->after('sent_at');
            $table->unsignedInteger('edit_attempts')->default(0)->after('edit_status');
            $table->text('edit_error')->nullable()->after('edit_attempts');
            $table->timestamp('edited_at')->nullable()->after('edit_error');
            $table->index(['edit_status', 'updated_at'], 'notification_logs_edit_status_updated_idx');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropIndex('notification_logs_edit_status_updated_idx');
            $table->dropColumn(['edit_status', 'edit_attempts', 'edit_error', 'edited_at']);
        });
    }
};

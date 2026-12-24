<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('trade_in_orders', function (Blueprint $table): void {
            $table->json('receipt_snapshot')->nullable()->after('quote_snapshot');
        });

        Schema::create('trade_in_order_photos', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->cascadeOnDelete();
            $table->string('disk', 32)->default('local');
            $table->string('path', 500);
            $table->string('mime_type', 100);
            $table->unsignedInteger('size');
            $table->unsignedSmallInteger('position');
            $table->timestamps();

            $table->unique(['order_id', 'position']);
        });

        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->string('message_kind', 16)->nullable()->after('message_id');
            $table->unsignedBigInteger('action_message_id')->nullable()->after('message_kind');
        });
    }

    public function down(): void
    {
        Schema::table('notification_logs', function (Blueprint $table): void {
            $table->dropColumn(['message_kind', 'action_message_id']);
        });
        Schema::dropIfExists('trade_in_order_photos');
        Schema::table('trade_in_orders', function (Blueprint $table): void {
            $table->dropColumn('receipt_snapshot');
        });
    }
};

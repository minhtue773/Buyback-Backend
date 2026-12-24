<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('telegram_accounts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('user_id')->unique()->constrained()->cascadeOnDelete();
            $table->unsignedBigInteger('telegram_user_id')->unique();
            $table->string('username', 255)->nullable();
            $table->boolean('is_verified')->default(false);
            $table->timestamp('linked_at')->nullable();
            $table->timestamps();
        });

        Schema::create('telegram_pending_actions', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->restrictOnDelete();
            $table->unsignedBigInteger('telegram_user_id');
            $table->string('chat_id', 64);
            $table->unsignedBigInteger('prompt_message_id');
            $table->string('action', 40);
            $table->timestamp('expires_at');
            $table->timestamp('consumed_at')->nullable();
            $table->timestamps();

            $table->unique(['chat_id', 'prompt_message_id']);
            $table->index(['telegram_user_id', 'expires_at']);
            $table->index(['order_id', 'action']);
        });

        Schema::create('telegram_callback_logs', function (Blueprint $table): void {
            $table->id();
            $table->string('callback_query_id', 100)->unique();
            $table->unsignedBigInteger('telegram_user_id');
            $table->string('chat_id', 64)->nullable();
            $table->unsignedBigInteger('message_id')->nullable();
            $table->foreignId('order_id')->nullable()->constrained('trade_in_orders')->nullOnDelete();
            $table->string('action', 40)->nullable();
            $table->string('status', 32)->default('received');
            $table->text('error')->nullable();
            $table->timestamps();

            $table->index(['telegram_user_id', 'created_at']);
            $table->index(['order_id', 'status']);
        });

        Schema::create('notification_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->restrictOnDelete();
            $table->string('channel', 32);
            $table->string('notification_type', 32);
            $table->string('chat_id', 64);
            $table->unsignedBigInteger('message_id')->nullable();
            $table->json('payload');
            $table->string('status', 32)->default('pending');
            $table->unsignedInteger('attempts')->default(0);
            $table->string('idempotency_key', 150)->unique();
            $table->text('error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->index(['status', 'created_at']);
            $table->index(['order_id', 'notification_type']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('notification_logs');
        Schema::dropIfExists('telegram_callback_logs');
        Schema::dropIfExists('telegram_pending_actions');
        Schema::dropIfExists('telegram_accounts');
    }
};

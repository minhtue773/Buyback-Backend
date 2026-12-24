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
        Schema::create('trade_in_orders', function (Blueprint $table): void {
            $table->id();
            $table->string('order_code', 40)->unique();
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('assigned_to')->nullable()->constrained('users')->nullOnDelete();

            $table->string('customer_name')->nullable();
            $table->string('customer_phone', 30)->nullable();

            $table->string('pkd_device_id', 100)->nullable();
            $table->string('pkd_variant_id', 100)->nullable();
            $table->string('device_name')->nullable();
            $table->string('variant_name')->nullable();
            $table->string('storage', 50)->nullable();
            $table->string('color', 100)->nullable();
            $table->string('imei', 32)->nullable()->index();
            $table->string('serial_number', 100)->nullable();
            $table->json('device_snapshot')->nullable();

            $table->unsignedBigInteger('quoted_price');
            $table->json('quote_snapshot');
            $table->timestamp('quoted_at');

            $table->unsignedBigInteger('supported_price')->nullable();
            $table->foreignId('supported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('supported_at')->nullable();
            $table->text('support_note')->nullable();

            $table->timestamp('customer_quoted_at')->nullable();
            $table->string('customer_response', 32)->nullable();
            $table->text('customer_response_note')->nullable();
            $table->timestamp('customer_responded_at')->nullable();

            $table->unsignedBigInteger('final_price')->nullable();
            $table->string('status', 32)->default('pending');
            $table->text('internal_note')->nullable();
            $table->text('cancellation_reason')->nullable();
            $table->timestamp('completed_at')->nullable();
            $table->timestamp('cancelled_at')->nullable();

            $table->string('idempotency_key', 100)->nullable()->unique();
            $table->timestamps();
            $table->softDeletes();

            $table->index(['status', 'created_at']);
            $table->index(['assigned_to', 'status']);
            $table->index(['created_by', 'status']);
        });

        Schema::create('trade_in_status_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->restrictOnDelete();
            $table->foreignId('actor_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('from_status', 32)->nullable();
            $table->string('to_status', 32);
            $table->text('note')->nullable();
            $table->json('metadata')->nullable();
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('trade_in_notes', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->restrictOnDelete();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->text('body');
            $table->timestamps();

            $table->index(['order_id', 'created_at']);
        });

        Schema::create('trade_in_price_support_logs', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('order_id')->constrained('trade_in_orders')->restrictOnDelete();
            $table->foreignId('supported_by')->nullable()->constrained('users')->nullOnDelete();
            $table->unsignedBigInteger('quoted_price');
            $table->unsignedBigInteger('supported_price');
            $table->text('support_note')->nullable();
            $table->timestamp('supported_at');
            $table->timestamps();

            $table->index(['order_id', 'supported_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('trade_in_price_support_logs');
        Schema::dropIfExists('trade_in_notes');
        Schema::dropIfExists('trade_in_status_logs');
        Schema::dropIfExists('trade_in_orders');
    }
};

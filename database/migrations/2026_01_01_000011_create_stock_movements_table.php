<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('stock_movements', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('bin_id')->nullable()->constrained('bins');
            $table->foreignId('order_id')->nullable()->constrained('orders');
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('pos_transaction_id')->nullable()->constrained('pos_transactions');
            $table->string('movement_type');
            $table->string('source_ref')->nullable();
            $table->integer('quantity');
            $table->string('status')->default('active');
            $table->boolean('affects_stock')->default(true);
            $table->dateTime('event_at')->nullable();
            $table->dateTime('recorded_at')->nullable();
            $table->text('notes')->nullable();
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->index(['item_id', 'location_id', 'event_at']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('stock_movements');
    }
};

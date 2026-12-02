<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('import_runs', function (Blueprint $table) {
            $table->id();
            $table->dateTime('started_at');
            $table->dateTime('finished_at')->nullable();
            $table->string('source_dir');
            $table->json('files')->nullable();
            $table->unsignedInteger('rows_inserted')->default(0);
            $table->unsignedInteger('rows_skipped')->default(0);
            $table->text('notes')->nullable();
            $table->timestamps();
        });

        Schema::create('locations', function (Blueprint $table) {
            $table->id();
            $table->string('code')->unique();
            $table->string('name');
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('bins', function (Blueprint $table) {
            $table->id();
            $table->foreignId('location_id')->constrained('locations');
            $table->string('code');
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->unique(['location_id', 'code']);
        });

        Schema::create('items', function (Blueprint $table) {
            $table->id();
            $table->string('sku')->unique();
            $table->string('jenis');
            $table->string('ukuran');
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('item_locations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('bin_id')->nullable()->constrained('bins');
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('orders', function (Blueprint $table) {
            $table->id();
            $table->string('order_no')->unique();
            $table->foreignId('pickup_location_id')->nullable()->constrained('locations');
            $table->string('status_pesanan');
            $table->string('status_internal');
            $table->dateTime('ordered_at');
            $table->date('paid_on')->nullable();
            $table->dateTime('recorded_at')->nullable();
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('order_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->foreignId('item_id')->constrained('items');
            $table->string('external_ref')->unique();
            $table->integer('qty');
            $table->integer('returned_qty')->default(0);
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->string('event_type');
            $table->string('event_ref')->unique();
            $table->string('status')->nullable();
            $table->string('outcome')->nullable();
            $table->integer('qty')->nullable();
            $table->dateTime('event_at')->nullable();
            $table->dateTime('changed_at')->nullable();
            $table->dateTime('packed_at')->nullable();
            $table->dateTime('stock_effect_at')->nullable();
            $table->dateTime('finished_at')->nullable();
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->index(['order_id', 'event_at']);
        });

        Schema::create('pos_transactions', function (Blueprint $table) {
            $table->id();
            $table->string('receipt_no')->unique();
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('order_id')->nullable()->constrained('orders');
            $table->string('status');
            $table->string('return_flag');
            $table->dateTime('recorded_at')->nullable();
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

        Schema::create('pos_transaction_items', function (Blueprint $table) {
            $table->id();
            $table->foreignId('pos_transaction_id')->constrained('pos_transactions');
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('bin_id')->nullable()->constrained('bins');
            $table->string('external_ref')->unique();
            $table->integer('qty');
            $table->dateTime('recorded_at')->nullable();
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
        });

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

        Schema::create('physical_stock_counts', function (Blueprint $table) {
            $table->id();
            $table->string('count_group_ref');
            $table->string('row_ref')->unique();
            $table->foreignId('item_id')->constrained('items');
            $table->foreignId('location_id')->constrained('locations');
            $table->foreignId('bin_id')->nullable()->constrained('bins');
            $table->string('status');
            $table->dateTime('started_at')->nullable();
            $table->dateTime('counted_at')->nullable();
            $table->integer('system_qty_at_time');
            $table->integer('counted_qty');
            $table->integer('recorded_diff');
            $table->string('natural_key', 191)->unique();
            $table->string('row_fingerprint', 64)->unique();
            $table->string('source_file');
            $table->string('source_sheet');
            $table->unsignedInteger('source_row');
            $table->timestamps();
            $table->index(['item_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('physical_stock_counts');
        Schema::dropIfExists('stock_movements');
        Schema::dropIfExists('pos_transaction_items');
        Schema::dropIfExists('pos_transactions');
        Schema::dropIfExists('order_events');
        Schema::dropIfExists('order_items');
        Schema::dropIfExists('orders');
        Schema::dropIfExists('item_locations');
        Schema::dropIfExists('items');
        Schema::dropIfExists('bins');
        Schema::dropIfExists('locations');
        Schema::dropIfExists('import_runs');
    }
};

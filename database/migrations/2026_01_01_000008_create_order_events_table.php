<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('order_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('order_id')->constrained('orders');
            $table->foreignId('order_item_id')->nullable()->constrained('order_items');
            $table->foreignId('location_id')->nullable()->constrained('locations');
            $table->string('event_type');
            $table->string('event_ref')->unique();
            $table->string('status')->nullable();
            $table->string('outcome')->nullable();
            $table->string('category')->nullable();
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
    }

    public function down(): void
    {
        Schema::dropIfExists('order_events');
    }
};

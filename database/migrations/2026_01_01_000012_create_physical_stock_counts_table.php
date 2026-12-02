<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }
};

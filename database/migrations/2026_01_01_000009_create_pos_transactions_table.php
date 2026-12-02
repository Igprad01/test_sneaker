<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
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
    }

    public function down(): void
    {
        Schema::dropIfExists('pos_transactions');
    }
};

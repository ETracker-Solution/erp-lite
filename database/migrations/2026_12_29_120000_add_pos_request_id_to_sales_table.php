<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            // Existing invoices and non-POS sales have no checkout identifier.
            $table->uuid('pos_request_id')->nullable()->unique();
            $table->char('pos_payload_hash', 64)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('sales', function (Blueprint $table) {
            $table->dropUnique(['pos_request_id']);
            $table->dropColumn(['pos_request_id', 'pos_payload_hash']);
        });
    }
};

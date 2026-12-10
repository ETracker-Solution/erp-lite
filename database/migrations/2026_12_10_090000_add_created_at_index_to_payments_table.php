<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Index only: lets the dashboard find today's payments without scanning the whole table.
 * No data is changed.
 */
return new class extends Migration
{
    private const INDEX = 'payments_created_at_idx';

    public function up(): void
    {
        if (Schema::hasIndex('payments', self::INDEX)) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->index('created_at', self::INDEX);
        });
    }

    public function down(): void
    {
        if (!Schema::hasIndex('payments', self::INDEX)) {
            return;
        }

        Schema::table('payments', function (Blueprint $table) {
            $table->dropIndex(self::INDEX);
        });
    }
};

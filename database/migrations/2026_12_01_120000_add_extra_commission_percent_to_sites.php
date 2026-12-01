<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('sites')) {
            return;
        }

        Schema::table('sites', function (Blueprint $table) {
            if (! Schema::hasColumn('sites', 'extra_commission_percent')) {
                $table->decimal('extra_commission_percent', 8, 2)->nullable();
            }
        });
    }

    public function down(): void
    {
        if (! Schema::hasTable('sites') || ! Schema::hasColumn('sites', 'extra_commission_percent')) {
            return;
        }

        Schema::table('sites', function (Blueprint $table) {
            $table->dropColumn('extra_commission_percent');
        });
    }
};

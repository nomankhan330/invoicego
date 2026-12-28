<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('products', 'tax_rate_label')) {
            Schema::table('products', function (Blueprint $table) {
                $table->string('tax_rate_label', 80)->nullable()->after('default_tax_rate');
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('products', 'tax_rate_label')) {
            Schema::table('products', function (Blueprint $table) {
                $table->dropColumn('tax_rate_label');
            });
        }
    }
};

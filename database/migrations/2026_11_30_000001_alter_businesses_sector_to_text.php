<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('businesses') || !Schema::hasColumn('businesses', 'sector')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `businesses` MODIFY `sector` TEXT NOT NULL');
        } else {
            Schema::table('businesses', function (Blueprint $table) {
                $table->text('sector')->change();
            });
        }
    }

    public function down(): void
    {
        if (!Schema::hasTable('businesses') || !Schema::hasColumn('businesses', 'sector')) {
            return;
        }

        $driver = DB::getDriverName();
        if (in_array($driver, ['mysql', 'mariadb'], true)) {
            DB::statement('ALTER TABLE `businesses` MODIFY `sector` VARCHAR(150) NOT NULL');
        } else {
            Schema::table('businesses', function (Blueprint $table) {
                $table->string('sector', 150)->change();
            });
        }
    }
};

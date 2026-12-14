<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasColumn('paquetes_int_postalshepper', 'observacion')) {
            Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
                $table->text('observacion')->nullable();
            });
        }
    }

    public function down(): void
    {
        if (Schema::hasColumn('paquetes_int_postalshepper', 'observacion')) {
            Schema::table('paquetes_int_postalshepper', function (Blueprint $table) {
                $table->dropColumn('observacion');
            });
        }
    }
};

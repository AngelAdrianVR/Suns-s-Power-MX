<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasColumn('service_orders', 'monitoring_credentials')) {
            return;
        }

        Schema::table('service_orders', function (Blueprint $table) {
            $table->json('monitoring_credentials')->nullable()->after('notes')
                ->comment('Credenciales del sistema de monitoreo: página, usuario, contraseña y enlace.');
        });
    }

    public function down(): void
    {
        if (! Schema::hasColumn('service_orders', 'monitoring_credentials')) {
            return;
        }

        Schema::table('service_orders', function (Blueprint $table) {
            $table->dropColumn('monitoring_credentials');
        });
    }
};

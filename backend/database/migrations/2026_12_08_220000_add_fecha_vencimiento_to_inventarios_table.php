<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * B8 (aprobada): vencimiento más próximo del stock de un producto en un almacén.
 * Aditiva y nullable: los registros existentes quedan en NULL («sin dato») y no se modifican.
 * Se actualiza al registrar entradas (solo si la fecha nueva es anterior) y en el ajuste por vencimiento.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->date('fecha_vencimiento')->nullable()->after('stock_maximo');
        });
    }

    public function down(): void
    {
        Schema::table('inventarios', function (Blueprint $table) {
            $table->dropColumn('fecha_vencimiento');
        });
    }
};

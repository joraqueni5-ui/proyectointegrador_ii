<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('aplicaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_alerta')->constrained('alertas')->cascadeOnUpdate()->restrictOnDelete();
            $table->unsignedSmallInteger('nro_aplicacion');
            $table->foreignId('id_producto')->constrained('productos')->cascadeOnUpdate()->restrictOnDelete();
            $table->decimal('dosis', 10, 3);
            $table->string('unidad', 10);
            $table->date('fecha_programada');
            $table->date('fecha_aplicacion')->nullable();
            $table->foreignId('id_usuario')->nullable()->constrained('users')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('id_factura')->nullable()->constrained('facturas')->cascadeOnUpdate()->nullOnDelete();
            $table->foreignId('id_movimiento')->nullable()->constrained('movimientos')->cascadeOnUpdate()->nullOnDelete();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index(['id_alerta', 'fecha_programada']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('aplicaciones');
    }
};

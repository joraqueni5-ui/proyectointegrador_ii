<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('seguimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('id_alerta')->constrained('alertas')->cascadeOnUpdate()->restrictOnDelete();
            $table->foreignId('id_usuario')->constrained('users')->cascadeOnUpdate()->restrictOnDelete();
            $table->enum('tipo', ['Revision', 'Aplicacion', 'Nota', 'Estado']);
            $table->date('fecha');
            $table->decimal('pct_plantas_afectadas', 5, 2)->nullable();
            $table->enum('nivel_severidad', ['Sin_afeccion', 'Leve', 'Moderada', 'Severa', 'Muy_severa'])->nullable();
            $table->foreignId('id_diagnostico')->nullable()->constrained('diagnosticos_cnn')->cascadeOnUpdate()->nullOnDelete();
            $table->text('observaciones')->nullable();
            $table->timestamps();

            $table->index(['id_alerta', 'tipo']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('seguimientos');
    }
};

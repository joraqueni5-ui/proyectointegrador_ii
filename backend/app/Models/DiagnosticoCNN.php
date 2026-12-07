<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiagnosticoCNN extends Model
{
    protected $table = 'diagnosticos_cnn';

    protected $fillable = [
        'id_inspeccion',
        'id_enfermedad',
        'ruta_fotografia',
        'ruta_mapa_calor',
        'nombre_archivo',
        'porcentaje_confianza',
        'top3_predicciones',
        'detalle_inferencia',
        'modelo_version',
        'nivel_severidad',
        'recomendacion',
        'estado_validacion',
        'validado_por',
        'observaciones_validacion',
        'fecha_validacion',
    ];

    protected $casts = [
        'top3_predicciones' => 'array',
        'detalle_inferencia' => 'array',
        'fecha_validacion' => 'datetime',
    ];

    /**
     * Pendientes en los que conviene mirar con más cuidado: confianza baja o poca diferencia entre
     * la 1.ª y la 2.ª clase (umbrales en config/diagnostico.php).
     */
    public function scopeConDuda($query)
    {
        return $query->where('estado_validacion', 'Pendiente')->where(function ($q) {
            $q->where('porcentaje_confianza', '<', config('diagnostico.duda_confianza'))
                ->orWhereRaw(
                    "NULLIF(detalle_inferencia::jsonb #>> '{validacion_prediccion,margen}', '')::numeric < ?",
                    [config('diagnostico.duda_margen')]
                );
        });
    }

    /** Margen entre la 1.ª y la 2.ª clase (puntos), si la CNN lo informó. */
    public function margenPrediccion(): ?float
    {
        $margen = data_get($this->detalle_inferencia, 'validacion_prediccion.margen');

        return is_numeric($margen) ? (float) $margen : null;
    }

    public function inspeccion()
    {
        return $this->belongsTo(Inspeccion::class, 'id_inspeccion');
    }

    public function enfermedad()
    {
        return $this->belongsTo(Enfermedad::class, 'id_enfermedad');
    }

    public function validadoPor()
    {
        return $this->belongsTo(User::class, 'validado_por');
    }

    public function alertas()
    {
        return $this->hasMany(Alerta::class, 'id_diagnostico');
    }
}

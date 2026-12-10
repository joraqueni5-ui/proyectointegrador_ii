<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Seguimiento extends Model
{
    protected $table = 'seguimientos';

    protected $fillable = [
        'id_alerta', 'id_usuario', 'tipo', 'fecha', 'pct_plantas_afectadas',
        'nivel_severidad', 'id_diagnostico', 'observaciones',
    ];

    protected $casts = [
        'fecha' => 'date:Y-m-d',
        'pct_plantas_afectadas' => 'float',
    ];

    public function alerta()
    {
        return $this->belongsTo(Alerta::class, 'id_alerta');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }

    public function diagnostico()
    {
        return $this->belongsTo(DiagnosticoCNN::class, 'id_diagnostico');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Aplicacion extends Model
{
    protected $table = 'aplicaciones';

    protected $fillable = [
        'id_alerta', 'nro_aplicacion', 'id_producto', 'dosis', 'unidad', 'fecha_programada',
        'fecha_aplicacion', 'id_usuario', 'id_factura', 'id_movimiento', 'observaciones',
    ];

    protected $casts = [
        'nro_aplicacion' => 'integer',
        'dosis' => 'float',
        'fecha_programada' => 'date:Y-m-d',
        'fecha_aplicacion' => 'date:Y-m-d',
    ];

    public function alerta()
    {
        return $this->belongsTo(Alerta::class, 'id_alerta');
    }

    public function producto()
    {
        return $this->belongsTo(Producto::class, 'id_producto');
    }

    public function usuario()
    {
        return $this->belongsTo(User::class, 'id_usuario');
    }
}

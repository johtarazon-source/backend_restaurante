<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Reserva extends Model
{
    public const ESTADOS = ['pendiente', 'confirmada', 'cancelada', 'finalizada'];

    protected $table = 'reservas';

    public $timestamps = true;

    protected $fillable = [
        'nombre_cliente',
        'telefono_cliente',
        'cantidad_personas',
        'fecha',
        'hora',
        'observaciones',
        'estado',
        'mesa_id',
    ];

    protected $casts = [
        'cantidad_personas' => 'integer',
        'mesa_id' => 'integer',
    ];

    public function mesa(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Mesa::class, 'mesa_id');
    }

    public function to_array(): array
    {
        return [
            'id' => (int) $this->id,
            'nombre_cliente' => $this->nombre_cliente,
            'telefono_cliente' => $this->telefono_cliente,
            'cantidad_personas' => (int) $this->cantidad_personas,
            'fecha' => $this->fecha,
            'hora' => $this->hora,
            'observaciones' => $this->observaciones,
            'estado' => $this->estado,
            'mesa_id' => (int) $this->mesa_id,
        ];
    }
}

<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Pedido extends Model
{
    public const ESTADOS = ['pendiente', 'en_preparacion', 'entregado', 'pagado', 'cancelado'];

    protected $table = 'pedidos';

    public $timestamps = true;

    protected $fillable = [
        'mesa_id',
        'fecha',
        'hora',
        'subtotal',
        'total',
        'estado',
    ];

    protected $casts = [
        'mesa_id' => 'integer',
        'subtotal' => 'decimal:2',
        'total' => 'decimal:2',
    ];

    public function detalles(): HasMany
    {
        return $this->hasMany(DetallePedido::class, 'pedido_id')->orderBy('id');
    }

    public function to_array(): array
    {
        return [
            'id' => (int) $this->id,
            'mesa_id' => (int) $this->mesa_id,
            'fecha' => $this->fecha,
            'hora' => $this->hora,
            'subtotal' => (string) $this->subtotal,
            'total' => (string) $this->total,
            'estado' => $this->estado,
            'detalles' => $this->relationLoaded('detalles')
                ? $this->detalles->map(fn (DetallePedido $detalle) => $detalle->to_array())->all()
                : [],
        ];
    }
}

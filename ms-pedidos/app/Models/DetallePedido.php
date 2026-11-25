<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DetallePedido extends Model
{
    protected $table = 'detalles_pedidos';

    public $timestamps = true;

    protected $fillable = [
        'pedido_id',
        'producto_id',
        'nombre_producto',
        'cantidad',
        'precio_unitario',
        'subtotal',
    ];

    protected $casts = [
        'pedido_id' => 'integer',
        'producto_id' => 'integer',
        'cantidad' => 'integer',
        'precio_unitario' => 'decimal:2',
        'subtotal' => 'decimal:2',
    ];

    public function pedido(): BelongsTo
    {
        return $this->belongsTo(Pedido::class, 'pedido_id');
    }

    public function to_array(): array
    {
        return [
            'id' => (int) $this->id,
            'pedido_id' => (int) $this->pedido_id,
            'producto_id' => (int) $this->producto_id,
            'nombre_producto' => $this->nombre_producto,
            'cantidad' => (int) $this->cantidad,
            'precio_unitario' => (string) $this->precio_unitario,
            'subtotal' => (string) $this->subtotal,
        ];
    }
}

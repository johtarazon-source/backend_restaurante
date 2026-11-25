<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProductoCatalogo extends Model
{
    protected $table = 'productos';

    protected $connection = 'productos';

    public $timestamps = false;

    protected $casts = [
        'precio' => 'decimal:2',
        'disponible' => 'boolean',
        'categoria_id' => 'integer',
    ];
}

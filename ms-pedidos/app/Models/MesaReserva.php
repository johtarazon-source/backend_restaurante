<?php

declare(strict_types=1);

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class MesaReserva extends Model
{
    protected $table = 'mesas';

    protected $connection = 'reservas';

    public $timestamps = false;

    protected $casts = [
        'capacidad' => 'integer',
    ];
}

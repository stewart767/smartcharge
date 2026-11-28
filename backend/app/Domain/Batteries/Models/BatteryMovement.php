<?php

namespace App\Domain\Batteries\Models;

use Illuminate\Database\Eloquent\Model;

class BatteryMovement extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'battery_id',
        'from_status',
        'to_status',
        'reference',
        'notes',
        'created_at',
    ];
}

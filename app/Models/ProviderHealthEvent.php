<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ProviderHealthEvent extends Model
{
    protected $fillable = ['provider', 'operation', 'status', 'latency_ms', 'fallback_used', 'is_demo'];

    protected $casts = ['fallback_used' => 'boolean', 'is_demo' => 'boolean'];
}

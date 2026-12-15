<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Chaque appel à l'IA et son coût en dollars. */
class AiUsage extends Model
{
    public const UPDATED_AT = null;

    protected $fillable = ['task', 'model', 'input_tokens', 'output_tokens', 'cost'];
    protected $casts = ['cost' => 'float'];

    public static function monthCost(): float
    {
        return (float) static::where('created_at', '>=', now()->startOfMonth())->sum('cost');
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MoveEval extends Model
{
    protected $guarded = [];

    protected $casts = [
        'ply' => 'integer',
        'eval_cp' => 'integer',
        'mate_in' => 'integer',
        'win_drop' => 'float',
    ];

    public function analysis(): BelongsTo
    {
        return $this->belongsTo(Analysis::class);
    }
}
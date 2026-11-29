<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Analysis extends Model
{
    protected $guarded = [];

    protected $casts = [
        'progress' => 'integer',
        'node_limit' => 'integer',
        'white_accuracy' => 'float',
        'black_accuracy' => 'float',
        'finished_at' => 'datetime',
    ];

    public function game(): BelongsTo
    {
        return $this->belongsTo(Game::class);
    }

    public function moveEvals(): HasMany
    {
        return $this->hasMany(MoveEval::class)->orderBy('ply');
    }
}
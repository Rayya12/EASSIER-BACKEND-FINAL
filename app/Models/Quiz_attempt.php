<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable(['study_id', 'total_score', 'started_at', 'submitted_at'])]
class Quiz_attempt extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'quiz_attempts';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $casts = [
        'started_at'   => 'datetime',
        'submitted_at' => 'datetime',
    ];

    public function study(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function answers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Answer::class, 'attempt_id');
    }
}

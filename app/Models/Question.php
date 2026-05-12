<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable(['question_text', 'ideal_answer', 'ideal_embedding', 'study_id', 'order_index'])]
class Question extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'questions';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $hidden = ['ideal_embedding']; // Jangan expose embedding ke client

    public function study(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function answers(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Answer::class);
    }
}

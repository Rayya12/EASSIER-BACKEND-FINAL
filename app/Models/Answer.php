<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable(['attempt_id', 'study_id', 'question_id', 'answer_text', 'answer_embedding', 'score'])]
class Answer extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'answer';

    protected $keyType = 'string';
    public $incrementing = false;

    public function quizAttempt(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Quiz_attempt::class, 'attempt_id');
    }

    public function study(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function question(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Question::class);
    }
}

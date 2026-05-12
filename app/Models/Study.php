<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable(['user_id', 'title', 'status'])]
class Study extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'studies';

    protected $keyType = 'string';
    public $incrementing = false;

    public function user(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function questions(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Question::class)->orderBy('order_index');
    }

    public function mnemonics(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Mnemonic::class);
    }

    public function quizAttempts(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(Quiz_attempt::class);
    }
}

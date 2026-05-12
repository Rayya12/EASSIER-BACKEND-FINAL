<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;

#[Fillable(['study_id', 'file_path', 'file_name'])]
class StudyDocument extends Model
{
    use HasFactory;
    use HasUuids;

    protected $table = 'study_documents';

    protected $keyType = 'string';
    public $incrementing = false;

    public function study(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Study::class);
    }

    public function chunks(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(StudyChunk::class)->orderBy('chunk_index');
    }
}
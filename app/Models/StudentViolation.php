<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class StudentViolation extends Model
{
    protected $fillable = [
        'student_id',
        'class_id',
        'violation_category_id',
        'points',
        'occurred_at',
        'description',
        'reported_by',
        'status',
        'voided_by',
        'void_reason',
    ];

    protected $casts = [
        'points' => 'integer',
        'occurred_at' => 'datetime',
    ];

    public function scopeRecorded(Builder $query): Builder
    {
        return $query->where($this->getTable() . '.status', 'recorded');
    }

    public function getReporterDisplayNameAttribute(): string
    {
        return $this->reporter?->teacher?->full_name
            ?? $this->reporter?->name
            ?? '-';
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class);
    }

    public function schoolClass(): BelongsTo
    {
        return $this->belongsTo(SchoolClass::class, 'class_id');
    }

    public function category(): BelongsTo
    {
        return $this->belongsTo(ViolationCategory::class, 'violation_category_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by');
    }

    public function voider(): BelongsTo
    {
        return $this->belongsTo(User::class, 'voided_by');
    }
}

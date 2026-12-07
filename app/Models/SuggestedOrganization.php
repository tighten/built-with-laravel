<?php

namespace App\Models;

use App\Enums\LaravelRuntime;
use App\Enums\SuggesterRelationship;
use App\Enums\SuggestionStatus;
use Illuminate\Database\Eloquent\Attributes\Guarded;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

#[Guarded(['id'])]
class SuggestedOrganization extends Model
{
    use HasFactory;

    public function getStatusAttribute(): SuggestionStatus
    {
        if ($this->approved_at) {
            return SuggestionStatus::Approved;
        }

        if ($this->rejected_at) {
            return SuggestionStatus::Rejected;
        }

        return SuggestionStatus::Unreviewed;
    }

    public function isAiFlaggedSpam(): bool
    {
        return (bool) ($this->ai_evaluation['spam'] ?? false);
    }

    public function scopeUnreviewed(Builder $query): Builder
    {
        return $query->whereNull('approved_at')->whereNull('rejected_at');
    }

    public function scopeApproved(Builder $query): Builder
    {
        return $query->whereNotNull('approved_at');
    }

    public function scopeRejected(Builder $query): Builder
    {
        return $query->whereNotNull('rejected_at');
    }

    protected function casts(): array
    {
        return [
            'sites' => 'array',
            'technologies' => 'array',
            'press_links' => 'array',
            'suggester_relationship' => SuggesterRelationship::class,
            'laravel_runtime' => LaravelRuntime::class,
            'ai_evaluation' => 'array',
            'approved_at' => 'datetime',
            'rejected_at' => 'datetime',
        ];
    }
}

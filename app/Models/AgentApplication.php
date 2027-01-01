<?php

namespace App\Models;

use App\Enums\AgentRequestStatus;
use App\Models\Concerns\HasAgentDocuments;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An application from the website's "Become an agent" page (App\Http\Controllers\AgentController).
 * Named "application" so it doesn't clash with the form request App\Http\Requests\AgentRequest.
 * Comes with the company's commercial register and tax card (HasAgentDocuments): needed to approve it.
 */
class AgentApplication extends Model
{
    use HasAgentDocuments;

    protected $table = 'agent_requests';

    protected $fillable = ['company_name', 'country', 'contact_name', 'email', 'phone_dial', 'phone'];

    protected $attributes = ['status' => 'pending'];

    protected function casts(): array
    {
        return [
            'status' => AgentRequestStatus::class,
            'approved_at' => 'datetime',
        ];
    }

    /** The agent account made (or upgraded) on approval. */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** "+966 501234567", or null without a number. */
    protected function fullPhone(): Attribute
    {
        return Attribute::get(fn () => $this->phone ? trim("{$this->phone_dial} {$this->phone}") : null);
    }

    public function scopePending(Builder $query): Builder
    {
        return $query->where('status', AgentRequestStatus::Pending);
    }

    /** Pending or under review: one per email (AgentRequest). */
    public function scopeOpen(Builder $query): Builder
    {
        return $query->whereIn('status', [AgentRequestStatus::Pending, AgentRequestStatus::Reviewing]);
    }
}

<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A message from the website's "Contact us" page (App\Http\Controllers\ContactController).
 * Admins and supervisors see every message and assign them to staff (step 61); a seller sees only the messages
 * assigned to them (Gate "view-contact-message", scope visibleTo()).
 */
class ContactMessage extends Model
{
    protected $fillable = ['name', 'email', 'phone_dial', 'phone', 'message'];

    protected function casts(): array
    {
        return [
            'is_read' => 'boolean',
            'assigned_to' => 'integer',
            'assigned_by' => 'integer',
            'assigned_at' => 'datetime',
        ];
    }

    /** "+966 501234567", or null without a number. */
    protected function fullPhone(): Attribute
    {
        return Attribute::get(fn () => $this->phone ? trim("{$this->phone_dial} {$this->phone}") : null);
    }

    /** The staff member following this message up (admin, supervisor or seller), or null when unassigned. */
    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    /** Who made the current assignment. */
    public function assignedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_by');
    }

    public function scopeUnread(Builder $query): Builder
    {
        return $query->where('is_read', false);
    }

    /** What $viewer can open: everything for admins and supervisors, only their own messages for anyone else. */
    public function scopeVisibleTo(Builder $query, ?User $viewer): Builder
    {
        return $viewer?->can('manage-content') ? $query : $query->where('assigned_to', $viewer?->id ?? 0);
    }

    public function markAsRead(): void
    {
        if (! $this->is_read) {
            $this->forceFill(['is_read' => true])->save();
        }
    }

    /**
     * Give the message to $to (null: unassign), done by $by. Returns false when nothing changed (same person), so
     * the time and the person who assigned it stay as they were and nobody is notified again.
     */
    public function assignTo(?User $to, User $by): bool
    {
        if ($this->assigned_to === $to?->id) {
            return false;
        }

        $this->forceFill([
            'assigned_to' => $to?->id,
            'assigned_by' => $to ? $by->id : null,
            'assigned_at' => $to ? now() : null,
        ])->save();

        return true;
    }
}

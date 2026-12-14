<?php

namespace App\Http\Controllers\Admin;

use App\Enums\UserRole;
use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use App\Models\User;
use App\Services\StaffNotifier;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

/**
 * Messages from the website's "Contact us" page: list (newest first; unread only, and by who they are assigned to),
 * read, assign to a staff member (step 61), mark unread, delete. Opening a message marks it as read.
 *
 * Admins and supervisors see and assign every message; a seller sees only the messages assigned to them
 * (ContactMessage::visibleTo(), Gate "view-contact-message"). Words: lang/{en,ar}/admin_contact_messages.php.
 */
class ContactController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user('admin');
        $assigns = $user->can('assign-contact-messages');
        $unreadOnly = $request->boolean('unread');
        // "me", "none" or a staff member's id; anything else shows everyone's. Only for people who assign: a seller's
        // list is already only theirs.
        $assigned = $assigns ? $this->assignedFilter($request->query('assigned')) : null;

        $visible = fn () => ContactMessage::query()->visibleTo($user);
        $messages = $visible()
            ->with('assignedTo:id,name')
            ->when($unreadOnly, fn (Builder $q) => $q->unread())
            ->when($assigned, fn (Builder $q, string $who) => match ($who) {
                'me' => $q->where('assigned_to', $user->id),
                'none' => $q->whereNull('assigned_to'),
                default => $q->where('assigned_to', (int) $who),
            })
            ->latest()
            ->paginate(15)
            ->withQueryString();

        return view('admin.contact-messages.index', [
            'messages' => $messages,
            'unreadOnly' => $unreadOnly,
            'assigned' => $assigned,
            'assigns' => $assigns,
            'unreadCount' => $visible()->unread()->count(),
            'mineCount' => $assigns ? $visible()->where('assigned_to', $user->id)->count() : null,
            'unassignedCount' => $assigns ? $visible()->whereNull('assigned_to')->count() : null,
            'assignees' => $assigns ? User::assignable()->get(['id', 'name', 'role']) : collect(),
        ]);
    }

    public function show(Request $request, ContactMessage $contactMessage): View
    {
        Gate::authorize('view-contact-message', $contactMessage);
        $contactMessage->markAsRead();
        $contactMessage->load('assignedTo:id,name,role', 'assignedBy:id,name');
        $assigns = $request->user('admin')->can('assign-contact-messages');

        return view('admin.contact-messages.show', [
            'msg' => $contactMessage,
            'assigns' => $assigns,
            'assignees' => $assigns ? User::assignable()->get(['id', 'name', 'role']) : collect(),
        ]);
    }

    /**
     * Assign the message to a staff member (admin, supervisor or seller, not the hidden super admin), or unassign it
     * (empty assigned_to). Admins and supervisors. The person it was given to gets a notification in the bell, unless
     * they gave it to themselves or it was already theirs.
     */
    public function assign(Request $request, ContactMessage $contactMessage, StaffNotifier $notifier): RedirectResponse
    {
        $staff = array_map(fn (UserRole $role) => $role->value, UserRole::staff());
        $data = $request->validate([
            'assigned_to' => ['nullable', 'integer', Rule::exists('users', 'id')->whereIn('role', $staff)],
        ], ['assigned_to.exists' => __('admin_contact_messages.assign.invalid')]);

        $by = $request->user('admin');
        $to = isset($data['assigned_to']) ? User::find($data['assigned_to']) : null;

        if ($contactMessage->assignTo($to, $by)) {
            $notifier->contactMessageAssigned($contactMessage, $to, $by);
        }

        return back()->with('status', $to
            ? __('admin_contact_messages.assign.saved', ['name' => $to->name])
            : __('admin_contact_messages.assign.removed'));
    }

    /** "Mark as unread": back to the list, as opening the message again would mark it read. */
    public function unread(ContactMessage $contactMessage): RedirectResponse
    {
        Gate::authorize('view-contact-message', $contactMessage);
        $contactMessage->forceFill(['is_read' => false])->save();

        return redirect()->route('admin.contact-messages.index')->with('status', __('admin_contact_messages.status.marked_unread'));
    }

    public function destroy(ContactMessage $contactMessage): RedirectResponse
    {
        $contactMessage->delete();

        return redirect()->route('admin.contact-messages.index')->with('status', __('admin_contact_messages.status.deleted'));
    }

    private function assignedFilter(mixed $value): ?string
    {
        return match (true) {
            in_array($value, ['me', 'none'], true) => $value,
            is_string($value) && ctype_digit($value) && (int) $value > 0 => $value,
            default => null,
        };
    }
}

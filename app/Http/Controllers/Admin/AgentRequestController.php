<?php

namespace App\Http\Controllers\Admin;

use App\Enums\AgentRequestStatus;
use App\Http\Controllers\Controller;
use App\Models\AgentApplication;
use App\Models\User;
use App\Notifications\AgentApproved;
use App\Notifications\ResetPassword;
use App\Services\AgentAccounts;
use App\Support\AgentDocuments;
use App\Support\Countries;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\Rule;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

/**
 * Applications from the website's "Become an agent" page: list (newest first, by status), details, and
 * the status the team moves them through (pending → reviewing → accepted / rejected).
 * "Accepted" is reached only by approving (admins: gate manage-users), which makes the agent account and emails
 * its sign-in details (App\Services\AgentAccounts, App\Notifications\AgentApproved). It needs the company's commercial
 * register and tax card (App\Support\AgentDocuments): the applicant sends them with the form, and an admin can add or
 * replace one here, e.g. for an application from before they were asked for.
 * The page's texts are edited in Admin → Cruise pages → Become an agent.
 *
 * Step 66: the list has a search (company, contact, email, mobile), a country filter and a sort, kept in the address
 * (status tabs and pages keep them); accepted agents can be sent a password reset link (sendResetLink).
 * Words: lang/{en,ar}/admin_agent_requests.php.
 */
class AgentRequestController extends Controller
{
    /** ?sort= values; newest first by default. */
    public const SORTS = ['newest', 'oldest', 'company'];

    public function index(Request $request): View
    {
        $status = AgentRequestStatus::tryFrom((string) $request->query('status'));
        $filters = [
            'q' => trim((string) $request->query('q')),
            'country' => strtoupper(trim((string) $request->query('country'))),
            'sort' => in_array($request->query('sort'), self::SORTS, true) ? $request->query('sort') : 'newest',
        ];

        // Search and country, without the status: the tabs count what matches them
        $matching = fn () => $this->search(AgentApplication::query(), $filters);

        $applications = $matching()
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($filters['sort'] === 'oldest', fn ($q) => $q->oldest()->orderBy('id'))
            ->when($filters['sort'] === 'company', fn ($q) => $q->orderBy('company_name')->orderBy('id'))
            ->when($filters['sort'] === 'newest', fn ($q) => $q->latest()->orderByDesc('id'))
            ->paginate(15)
            ->withQueryString();

        // Countries the applications are from, named in English like the rest of the panel, A to Z
        $countries = AgentApplication::query()->whereNotNull('country')->where('country', '!=', '')->distinct()->pluck('country')
            ->mapWithKeys(fn ($code) => [strtoupper($code) => Countries::name($code, 'en')])->sort()->all();

        return view('admin.agent-requests.index', [
            'applications' => $applications,
            'status' => $status,
            'filters' => $filters,
            'filtered' => $filters['q'] !== '' || $filters['country'] !== '',
            'countries' => $countries,
            'counts' => $matching()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
        ]);
    }

    /**
     * Words of the search in company name (Arabic or English, as typed), contact name, email or mobile; a mobile is
     * found however it is typed: "+966 50 123 4567", "0501234567", "966501234567" (numbers are stored as
     * phone_dial "+966" + phone "501234567", so 9 digits or more are matched on their last 9).
     */
    private function search(Builder $query, array $filters): Builder
    {
        if ($filters['country'] !== '') {
            $query->where('country', $filters['country']);
        }
        if ($filters['q'] === '') {
            return $query;
        }
        $like = '%'.addcslashes($filters['q'], '%_\\').'%';
        $digits = preg_replace('/\D+/', '', $filters['q']);

        return $query->where(function (Builder $w) use ($like, $digits) {
            $w->where('company_name', 'like', $like)
                ->orWhere('contact_name', 'like', $like)
                ->orWhere('email', 'like', $like);
            if (strlen($digits) >= 3) {
                $w->orWhere('phone', 'like', '%'.(strlen($digits) >= 9 ? substr($digits, -9) : $digits).'%');
            }
        });
    }

    public function show(AgentApplication $agentRequest): View
    {
        return view('admin.agent-requests.show', [
            'application' => $agentRequest->load('user'),
            // Not yet approved, but the email already has an account: it can't be approved (AgentAccounts)
            'existingAccount' => $agentRequest->user_id ? null : User::whereRaw('lower(email) = ?', [strtolower(trim($agentRequest->email))])->first(),
            // Nor without its commercial register and tax card
            'documentsMissing' => $agentRequest->missingDocuments() !== [],
        ]);
    }

    /** The applicant's commercial register or tax card, in the browser or (?download=1) as a download. */
    public function document(Request $request, AgentApplication $agentRequest, string $document): StreamedResponse
    {
        return AgentDocuments::response($agentRequest, $document, $request->boolean('download'));
    }

    /** One document added or replaced by an admin, until the application is approved (then: Agents → Edit). */
    public function uploadDocument(Request $request, AgentApplication $agentRequest, string $document): RedirectResponse
    {
        if ($agentRequest->status === AgentRequestStatus::Accepted) {
            return back()->with('error', 'This application was approved. Change the documents on the agent\'s account, under Agents.');
        }

        $files = $request->validate(AgentDocuments::rules(documents: [$document]), AgentDocuments::messages());
        AgentDocuments::save($agentRequest, $files);

        return redirect()->route('admin.agent-requests.show', $agentRequest)->with('status', AgentDocuments::label($document).' saved.');
    }

    public function update(Request $request, AgentApplication $agentRequest): RedirectResponse
    {
        $data = $request->validate(['status' => [
            'required',
            // Accepting makes an account, so it has its own button (approve)
            Rule::enum(AgentRequestStatus::class)->except([AgentRequestStatus::Accepted]),
        ]]);

        if ($agentRequest->status === AgentRequestStatus::Accepted) {
            return back()->with('error', 'This application was approved. To take agent rates away, change the account type under Agents.');
        }

        // Not mass assignable, so the public form can never set it
        $agentRequest->status = AgentRequestStatus::from($data['status']);
        $agentRequest->save();

        return back()->with('status', 'Status updated.');
    }

    /** Approve: agent account (new, or the customer account with this email) + sign-in details by email. */
    public function approve(Request $request, AgentApplication $agentRequest, AgentAccounts $accounts): RedirectResponse
    {
        $data = $request->validate(['agent_tier_id' => ['nullable', Rule::exists('agent_tiers', 'id')]]);

        if ($agentRequest->status === AgentRequestStatus::Accepted) {
            return back()->with('error', 'This application is already approved.');
        }

        [$user, $password] = $accounts->approve($agentRequest, isset($data['agent_tier_id']) ? (int) $data['agent_tier_id'] : null);

        return $this->sendSignInDetails($user, $agentRequest, $password, 'Approved: '.$agentRequest->company_name.' is now an agent');
    }

    /** A new temporary password, emailed again (the first email never arrived, or the agent lost it). */
    public function resendCredentials(AgentApplication $agentRequest, AgentAccounts $accounts): RedirectResponse
    {
        $user = $agentRequest->user;
        if (! $user?->isAgent()) {
            return back()->with('error', 'This application has no agent account.');
        }

        return $this->sendSignInDetails($user, $agentRequest, $accounts->resetPassword($user), 'A new temporary password was made');
    }

    /**
     * A "Reset your password" link (the website's own, App\Notifications\ResetPassword: valid 60 minutes, at most one a
     * minute per account), in the language the admin picks. Unlike "Send new password", the current password keeps
     * working until the agent sets a new one.
     */
    public function sendResetLink(Request $request, AgentApplication $agentRequest): RedirectResponse
    {
        $lang = $request->validate(['lang' => ['required', Rule::in(['en', 'ar'])]])['lang'];
        $user = $agentRequest->user;
        if (! $user?->isAgent()) {
            return back()->with('error', __('admin_agent_requests.reset.no_account'));
        }

        $result = Password::broker()->sendResetLink(['email' => $user->email], function (User $user, string $token) use ($lang) {
            $user->notify((new ResetPassword($token))->locale($lang));
        });

        return match ($result) {
            Password::RESET_LINK_SENT => back()->with('status', __('admin_agent_requests.reset.sent', [
                'email' => $user->email, 'minutes' => (int) config('auth.passwords.'.config('auth.defaults.passwords').'.expire'),
            ])),
            Password::RESET_THROTTLED => back()->with('error', __('admin_agent_requests.reset.throttled')),
            default => back()->with('error', __('admin_agent_requests.reset.failed')),
        };
    }

    /**
     * Sent now, not queued (see AgentApproved). The account is saved either way; if the email fails the admin is told,
     * and "Send new password" tries again with a fresh password.
     */
    private function sendSignInDetails(User $user, AgentApplication $application, ?string $password, string $done): RedirectResponse
    {
        try {
            $user->notify(new AgentApproved($application->company_name, $password));
        } catch (Throwable $e) {
            report($e);

            return back()->with('error', "{$done}, but the email to {$user->email} could not be sent. Check the mail settings, then use \"Send new password\".");
        }

        return back()->with('status', "{$done}. Sign-in details were emailed to {$user->email}.");
    }
}

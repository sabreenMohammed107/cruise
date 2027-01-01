<?php

namespace App\Http\Controllers;

use App\Http\Requests\AgentRequest;
use App\Models\AgentApplication;
use App\Models\HomeSection;
use App\Rules\BusinessEmail;
use App\Support\AgentDocuments;
use App\Support\ScDataPresenter;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\View\View;

/**
 * "Become an agent" page: texts from Admin → Cruise pages → Become an agent (config/pages.php), and the
 * application form with the company's commercial register and tax card (read in Admin → Agents → Agent requests).
 */
class AgentController extends Controller
{
    public function show(Request $request, ScDataPresenter $presenter): View
    {
        return view('pages.agents', [
            'scData' => $presenter->minimal($request->user('web')),
            'sections' => HomeSection::forPage('agents'),
        ]);
    }

    public function store(AgentRequest $request): RedirectResponse|JsonResponse
    {
        // A bot filled the hidden field: answer as usual so it learns nothing, but keep nothing
        if (! $request->isBot()) {
            $email = strtolower(trim((string) $request->input('email')));
            $domain = BusinessEmail::domainOf($email);
            // A double click sends the form twice at once: both pass AgentRequest's "already applied" check before
            // either is saved. Same for two people of one company applying at the same moment and the
            // one-agent-per-domain check. One save per domain at a time, checked again inside the lock; the second
            // request finds the first application and just shows the same "sent" message.
            Cache::lock('agent-application:'.sha1((string) $domain), 10)->block(5, function () use ($request, $email, $domain) {
                if (! AgentApplication::open()->whereRaw('lower(email) = ?', [$email])->exists() && ! AgentRequest::domainIsFull($domain)) {
                    AgentDocuments::save(new AgentApplication($request->toSave()), $request->documents());
                }
            });
        }

        // The page sends the form in the background, so the chosen files stay when a field needs fixing
        // (assets/js/file-fields.js); without the script it is an ordinary form
        return $request->expectsJson()
            ? response()->json(['sent' => true])
            : redirect()->to(route('agents').'#apply')->with('agent_sent', true);
    }
}

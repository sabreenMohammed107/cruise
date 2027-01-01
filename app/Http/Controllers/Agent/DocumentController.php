<?php

namespace App\Http\Controllers\Agent;

use App\Http\Controllers\Controller;
use App\Support\AgentDocuments;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Agent portal → Company documents (/agent/documents): the signed-in agent's own commercial register and tax card
 * (App\Support\AgentDocuments). There is no account in the address, so one agent can never ask for another's file.
 *
 * Agents from before the documents were asked for can add the ones they never sent; nothing in the portal waits for
 * them. Once sent, only our team replaces a document (Admin → Agents → Edit): it is what the account was approved on.
 */
class DocumentController extends Controller
{
    public function index(): View
    {
        return view('agent.documents');
    }

    public function show(Request $request, string $document): StreamedResponse
    {
        return AgentDocuments::response($request->user(), $document, $request->boolean('download'));
    }

    public function store(Request $request, string $document): RedirectResponse
    {
        $agent = $request->user();
        if ($agent->hasDocument($document)) {
            return redirect()->route('agent.documents')->withErrors([$document => __('agent.documents.already')]);
        }

        $files = $request->validate(AgentDocuments::rules(documents: [$document]), AgentDocuments::messages());
        AgentDocuments::save($agent, $files);

        return redirect()->route('agent.documents')->with('status', __('agent.documents.saved', ['document' => AgentDocuments::label($document)]));
    }
}

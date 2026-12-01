<?php

namespace App\Http\Controllers;

use App\Support\ScDataPresenter;
use App\Support\Terms;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Terms & conditions and cancellation policy in the page language (sc_lang), from config/cruise_terms.php through
 * App\Support\Terms: the same text as the pop-up (core.js SC.ui.openTerms), which loads its sections from data().
 */
class TermsController extends Controller
{
    /** GET /terms: the page, for direct links (footer, emails, sharing). */
    public function show(Request $request, ScDataPresenter $presenter): View
    {
        return view('pages.terms', [
            'scData' => $presenter->minimal($request->user('web')),
            'terms' => Terms::full(),
        ]);
    }

    /** GET /terms/data: the sections for the pop-up, in the page language. */
    public function data(): JsonResponse
    {
        $terms = Terms::full();
        $terms['updated'] = $terms['updated']?->toDateString();

        return response()->json($terms)->header('Vary', 'Cookie');
    }
}

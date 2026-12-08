<?php

namespace App\Http\Controllers;

use App\Models\HomeSection;
use App\Models\Sailing;
use App\Support\DestinationsPage;
use App\Support\ScDataPresenter;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Template pages whose content is rendered by their page script from SC_DATA (decision D1), except the destinations
 * page, which is rendered on the server since step 21.
 */
class PageController extends Controller
{
    public function __construct(private ScDataPresenter $presenter) {}

    public function home(Request $request): View
    {
        // Section headings, buttons and photos are server-rendered from the admin's Homepage screen
        return $this->page('pages.home', $request)->with('home', HomeSection::forHome());
    }

    public function ship(Request $request): View
    {
        return $this->page('pages.ship', $request)->with('sections', HomeSection::forPage('ship'));
    }

    /**
     * Rendered on the server (step 21): the ports and their nearest sailings are in the HTML, so the page shows at once
     * and only needs the small SC_DATA core.js uses (no cruises, cabins or prices for the page script to draw).
     */
    public function destinations(Request $request): View
    {
        return view('pages.destinations', [
            'scData' => $this->presenter->minimal($request->user('web')),
            'sections' => HomeSection::forPage('destinations'),
            'ports' => DestinationsPage::ports(),
        ]);
    }

    public function catalog(Request $request): View
    {
        return $this->page('pages.catalog', $request)->with([
            'sections' => HomeSection::forPage('catalog'),
            // The "N sailings" heading before catalog.js filters (so the HTML never says "0 sailings")
            'sailingCount' => Sailing::upcoming()->whereHas('cruise', fn ($q) => $q->active())->count(),
        ]);
    }

    private function page(string $view, Request $request): View
    {
        return view($view, ['scData' => $this->presenter->make($request->user('web'))]);
    }
}

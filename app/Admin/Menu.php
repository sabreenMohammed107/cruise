<?php

namespace App\Admin;

use App\Models\AgentApplication;
use App\Models\AssistantConversation;
use App\Models\Booking;
use App\Models\ContactMessage;

/**
 * The admin sidebar (admin.partials.nav), laid out like the safeer dashboard: single links with an icon,
 * and collapsible groups whose links have a bullet. The group holding the current page starts open.
 * Admins get the whole panel; supervisors too, without the people sections (Customers, Admins & staff, Agents:
 * gate "manage-users", routes/admin.php); sellers their dashboard, analytics, the bookings assigned to them, reports on those and the contact messages assigned
 * to them (step 61).
 *
 * Node: ['label', 'icon', 'href', 'active', 'badge'?, 'badge_title'?] or ['label', 'icon', 'children' => [...], 'active'].
 */
final class Menu
{
    /** @return list<array> */
    public static function build(): array
    {
        $user = auth('admin')->user();
        $nodes = $user?->can('manage-content') ? self::admin($user->can('manage-users')) : self::seller((int) $user?->id);

        return array_map(fn ($node) => isset($node['children'])
            ? $node + ['active' => collect($node['children'])->contains('active', true)]
            : $node, $nodes);
    }

    private static function seller(int $id): array
    {
        $awaiting = Booking::atStage('new')->visibleTo(request()->user())->where('seller_id', $id)->count();

        return [
            self::link('Dashboard', 'grid', 'admin.dashboard', ['admin.dashboard']),
            self::link('Analytics', 'pulse', 'admin.analytics', ['admin.analytics', 'admin.analytics.*']),
            self::link('My bookings', 'ticket', 'admin.bookings.index', ['admin.bookings.*']) + ['badge' => $awaiting ?: null],
            self::reports(),
            // The contact messages assigned to them (step 61), with how many are unread
            self::link('My messages', 'chat', 'admin.contact-messages.index', ['admin.contact-messages.*'])
                + ['badge' => ContactMessage::unread()->where('assigned_to', $id)->count() ?: null, 'badge_title' => 'Unread'],
        ];
    }

    private static function admin(bool $managesUsers): array
    {
        $awaiting = Booking::atStage('new')->visibleTo(request()->user())->count();

        return [
            self::link('Dashboard', 'grid', 'admin.dashboard', ['admin.dashboard']),
            self::link('Analytics', 'pulse', 'admin.analytics', ['admin.analytics', 'admin.analytics.*']),
            self::link('Bookings', 'ticket', 'admin.bookings.index', ['admin.bookings.*']) + ['badge' => $awaiting ?: null],
            self::reports(),

            self::group('Cruises', 'ship', [
                self::link('Cruises list', null, 'admin.cruises.index', ['admin.cruises.index', 'admin.cruises.edit', 'admin.cruises.sailings.*', 'admin.sailings.*']),
                self::link('Add cruise', null, 'admin.cruises.create', ['admin.cruises.create']),
                self::link('Archive', null, 'admin.cruises.archive', ['admin.cruises.archive']),
                self::resource(Resources\PortResource::class),
                self::resource(Resources\HighlightResource::class),
                self::resource(Resources\CruisePackageResource::class),
                self::resource(Resources\CabinCategoryResource::class),
                self::resource(Resources\DestinationResource::class),
            ]),

            self::group('Ship', 'anchor', [
                self::resource(Resources\ShipResource::class),
                self::resource(Resources\ShipSpecResource::class),
                self::resource(Resources\ShipZoneResource::class),
                self::resource(Resources\FacilityResource::class),
                self::resource(Resources\ShipEssentialResource::class),
                self::resource(Resources\ShipFaqResource::class),
            ]),

            self::group('Website content', 'edit', [
                self::link('Homepage', null, 'admin.home-sections.index', ['admin.home-sections.*']),
                self::link('Cruise pages', null, 'admin.pages.index', ['admin.pages.*']),
                self::link('Footer & contact', null, 'admin.site-settings.edit', ['admin.site-settings.*']),
                self::resource(Resources\TestimonialResource::class),
            ]),

            self::group('Pricing & offers', 'tag', [
                self::resource(Resources\OfferResource::class),
                self::resource(Resources\PromoCodeResource::class),
                self::resource(Resources\AgeBandResource::class),
                self::link('Currency', null, 'admin.currency.edit', ['admin.currency.*']),
                self::link('Port taxes', null, 'admin.port-tax.edit', ['admin.port-tax.*']),
            ]),

            ...($managesUsers ? self::people() : []),

            self::link('Contact messages', 'chat', 'admin.contact-messages.index', ['admin.contact-messages.*'])
                + ['badge' => ContactMessage::unread()->count() ?: null, 'badge_title' => 'Unread'],
            ...(auth('admin')->user()?->can('manage-assistant') ? [
                self::link('Assistant chats', 'chat', 'admin.assistant.index', ['admin.assistant.*'])
                    // "Renew" when the tickets package is used up or over (renewed on this page), else today's chats
                    + (\App\Services\Assistant\Tickets::enforced() && ! \App\Services\Assistant\Tickets::allows()
                        ? ['badge' => 'Renew', 'badge_title' => 'The tickets package is used up or over']
                        : ['badge' => AssistantConversation::where('user_messages', '>', 0)->where('created_at', '>=', today())->count() ?: null, 'badge_title' => 'Chats today']),
            ] : []),
            ...(auth('admin')->user()?->can('manage-assistant-tickets') ? [
                self::link('Assistant tickets', 'ticket', 'admin.assistant-tickets.index', ['admin.assistant-tickets.*']),
            ] : []),
            self::resource(Resources\NewsletterSubscriberResource::class, 'mail'),
        ];
    }

    /** Customers, Admins & staff and Agents: admins only. */
    private static function people(): array
    {
        return [
            self::group('Customers', 'user', [
                self::link('Customers list', null, 'admin.customers.index', ['admin.customers.index', 'admin.customers.edit', 'admin.customers.show']),
                self::link('Add customer', null, 'admin.customers.create', ['admin.customers.create']),
            ]),

            self::group('Admins & staff', 'shield', [
                self::link('Staff list', null, 'admin.users.index', ['admin.users.index', 'admin.users.edit']),
                self::link('Add staff member', null, 'admin.users.create', ['admin.users.create']),
            ]),

            self::group('Agents', 'award', [
                self::link('Agent requests', null, 'admin.agent-requests.index', ['admin.agent-requests.*'])
                    + ['badge' => AgentApplication::pending()->count() ?: null, 'badge_title' => 'Pending'],
                self::resource(Resources\AgentResource::class),
                self::resource(Resources\AgentTierResource::class),
                self::resource(Resources\AgentRateResource::class),
                ['label' => 'Agents page texts', 'icon' => null, 'href' => route('admin.pages.index').'#page-agents', 'active' => request()->is('admin/pages/agents/*')],
            ]),
        ];
    }

    /** Reports: the list, then every report the user may open (Report::ability()), e.g. the Agents report (admins). */
    private static function reports(): array
    {
        $key = request()->routeIs('admin.reports.show', 'admin.reports.export') ? request()->route('key') : null;
        $user = auth('admin')->user();

        return self::group('Reports', 'chart', [
            self::link('All reports', null, 'admin.reports.index', ['admin.reports.index']),
            ...collect(\App\Reports\Report::all())
                ->filter(fn ($r) => ! $r::ability() || $user?->can($r::ability()))
                ->map(fn ($r) => ['label' => $r::title(), 'icon' => null, 'href' => route('admin.reports.show', $r::key()), 'active' => $key === $r::key()])
                ->values()->all(),
        ]);
    }

    private static function link(string $label, ?string $icon, string $route, array $active): array
    {
        return ['label' => $label, 'icon' => $icon, 'href' => route($route), 'active' => request()->routeIs(...$active)];
    }

    /** @param  class-string<resource>  $resource */
    private static function resource(string $resource, ?string $icon = null): array
    {
        return self::link($resource::$label, $icon, $resource::routeName('index'), ['admin.'.$resource::$slug.'.*']);
    }

    private static function group(string $label, string $icon, array $children): array
    {
        return ['label' => $label, 'icon' => $icon, 'children' => $children];
    }
}

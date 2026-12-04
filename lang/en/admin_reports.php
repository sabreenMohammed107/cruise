<?php

// Admin → Reports words (the panel shows in English; Arabic in lang/ar/admin_reports.php). Step 44: Agents report.
return [
    'agents' => [
        'title' => 'Agents',
        'description' => 'Every agent with their bookings, net sales and commission: who books, who has not booked yet. Excel with every agent and totals.',
        'all_time' => 'All time',

        // Filters
        'activity' => 'Activity',
        'activity_all' => 'All agents',
        'activity_with' => 'With bookings',
        'activity_without' => 'No bookings',
        'search' => 'Search',
        'search_placeholder' => 'Name, agency, email or phone',
        'table_filters' => 'Table filters',

        // Cards
        'kpi_agents' => 'Total agents',
        'kpi_agents_hint' => 'Agent accounts registered',
        'kpi_with' => 'Agents with bookings',
        'kpi_with_hint' => ':percent of agents booked in this period',
        'kpi_without' => 'Agents without bookings',
        'kpi_without_hint' => 'No booking in this period',
        'kpi_bookings' => 'Agent bookings',
        'kpi_bookings_hint' => ':confirmed confirmed · :cancelled cancelled',
        'kpi_revenue' => 'Agent sales (net)',
        'kpi_revenue_hint' => 'After commission, cancelled bookings left out',
        'kpi_commission' => 'Agent commission',
        'kpi_commission_hint' => 'Cancelled bookings left out',

        // Table
        'table_title' => 'Agents',
        'table_note' => 'Bookings made in the period. Net sales and commission leave cancelled bookings out. The Excel file lists every matching agent with totals.',
        'col_agent' => 'Agent',
        'col_agency' => 'Agency',
        'col_type' => 'Agent type',
        'col_email' => 'Email',
        'col_phone' => 'Phone',
        'col_contact' => 'Email & phone',
        'col_activity' => 'Activity',
        'col_bookings' => 'Bookings',
        'col_revenue' => 'Net sales',
        'col_commission' => 'Commission',
        'col_last_booking' => 'Last booking',
        'col_joined' => 'Joined',
        'col_dates' => 'Last booking · Joined',
        'active' => 'Active',
        'inactive' => 'No bookings',
        'confirmed' => 'Confirmed',
        'cancelled' => 'Cancelled',
        'never' => 'Never',
        'total' => 'Total',
        'total_agents' => '{1} Total: :count agent|[0,*] Total: :count agents',
        'showing' => 'Showing :from–:to of :total agents',
        'none' => 'No agents match these filters.',

        // Excel
        'sheet_summary' => 'Summary',
        'sheet_agents' => 'Agents',
        'key_figures' => 'Key figures',
    ],
];

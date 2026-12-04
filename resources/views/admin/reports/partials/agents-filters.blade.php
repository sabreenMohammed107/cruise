{{-- The Agents report's own fields in the report filter form (App\Reports\AgentsReport::filterView). --}}
@php($o = $report->options(request()))
<div>
  <label for="report-activity" class="label">{{ __('admin_reports.agents.activity') }}</label>
  <select id="report-activity" name="activity" class="field !py-2 !w-auto">
    @foreach (\App\Reports\AgentsReport::ACTIVITY as $value)
      <option value="{{ $value }}" @selected($o['activity'] === $value)>{{ __('admin_reports.agents.activity_'.$value) }}</option>
    @endforeach
  </select>
</div>
<div>
  <label for="report-q" class="label">{{ __('admin_reports.agents.search') }}</label>
  <input id="report-q" type="search" name="q" value="{{ $o['q'] }}" maxlength="100" placeholder="{{ __('admin_reports.agents.search_placeholder') }}" class="field !py-2 !w-64">
</div>

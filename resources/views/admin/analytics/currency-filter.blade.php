{{-- Admin → Analytics, in the filter form (AnalyticsReport::filterView): the currency the amounts are shown in. --}}
<div>
  <label for="analytics-currency" class="label">Amounts in</label>
  <select id="analytics-currency" name="currency" class="field !py-2 !w-auto">
    <option value="">USD</option>
    <option value="egp" @selected($currency === 'EGP')>EGP (each day's rate)</option>
  </select>
</div>

{{-- One App\Admin\Field in the template's form style. --}}
@php
  $name = $field->name;
  $value = $field->display($record);
  $error = $errors->first($name) ?: $errors->first($name.'.*');
  $readonly = $record && $field->readonlyOnEdit;
  $invalid = $error ? 'is-invalid' : '';
@endphp
<div class="{{ $field->wide ? 'sm:col-span-2' : '' }}"
     @if ($field->showWhen) data-show-when="{{ $field->showWhen[0] }}" data-show-values="{{ implode(',', $field->showWhen[1]) }}" @endif>
  @if ($field->type === 'heading')
    {{-- Section heading (Field::heading) --}}
    <div class="pt-4 mt-2 border-t border-line">
      <h2 class="font-display font-semibold text-lg">{{ $field->label }}</h2>
      @if ($field->help)<p class="text-sm text-muted mt-0.5">{{ $field->help }}</p>@endif
    </div>
  @elseif ($field->type === 'checkbox')
    <input type="hidden" name="{{ $name }}" value="0">
    <label class="flex items-center gap-3 cursor-pointer mt-6">
      <input type="checkbox" name="{{ $name }}" value="1" class="check" @checked($value)>
      <span class="font-semibold">{{ $field->label }}</span>
    </label>
  @else
    <label class="label" for="f-{{ $name }}">{{ $field->label }}</label>

    @switch($field->type)
      @case('textarea')
      @case('lines')
        <textarea id="f-{{ $name }}" name="{{ $name }}" rows="{{ $field->type === 'lines' ? 5 : 4 }}" class="field {{ $invalid }}" @readonly($readonly) @if ($field->rtl) dir="rtl" lang="ar" @endif>{{ $value }}</textarea>
        @break

      @case('select')
        <select id="f-{{ $name }}" name="{{ $name }}" class="field {{ $invalid }}" @disabled($readonly)>
          @foreach ($field->options as $optValue => $optLabel)
            <option value="{{ $optValue }}" @selected((string) $value === (string) $optValue)>{{ $optLabel }}</option>
          @endforeach
        </select>
        @break

      @case('checkboxes')
        {{-- A long list (e.g. nationalities) scrolls in its own box --}}
        <div class="flex flex-wrap gap-x-5 gap-y-2 mt-1 {{ count($field->options) > 24 ? 'max-h-56 overflow-y-auto rounded-xl border border-line p-3' : '' }}">
          @foreach ($field->options as $optValue => $optLabel)
            <label class="flex items-center gap-2 cursor-pointer text-sm">
              <input type="checkbox" name="{{ $name }}[]" value="{{ $optValue }}" class="check" @checked(in_array((string) $optValue, array_map('strval', (array) $value), true))> {{ $optLabel }}
            </label>
          @endforeach
        </div>
        @break

      @case('checkbox-groups')
        {{-- Field::checkboxGroups(): one box per group (e.g. a cruise and its sailings). The group's own tick box
             (not sent) ticks or clears all of it, and shows "some" while only part is ticked. --}}
        @php($picked = array_map('strval', (array) $value))
        <div class="grid gap-3 mt-1" data-checkbox-groups>
          @forelse ($field->options as $group => $items)
            <div class="rounded-xl border border-line p-3 sm:p-4" data-group>
              <div class="flex flex-wrap items-center justify-between gap-2">
                <label class="flex items-center gap-2 cursor-pointer font-bold">
                  <input type="checkbox" class="check" data-group-all aria-label="All sailings of {{ $group }}"> {{ $group }}
                </label>
                <span class="text-xs text-muted" data-group-count></span>
              </div>
              <div class="mt-3 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-5 gap-y-2">
                @foreach ($items as $optValue => $optLabel)
                  <label class="flex items-center gap-2 cursor-pointer text-sm">
                    <input type="checkbox" name="{{ $name }}[]" value="{{ $optValue }}" class="check" data-group-item @checked(in_array((string) $optValue, $picked, true))> {{ $optLabel }}
                  </label>
                @endforeach
              </div>
            </div>
          @empty
            <p class="text-sm text-muted">Nothing to choose yet.</p>
          @endforelse
        </div>
        <script>
          (() => {
            const root = document.currentScript.previousElementSibling;
            const sync = (group) => {
              const items = [...group.querySelectorAll('[data-group-item]')];
              const on = items.filter((i) => i.checked).length;
              const all = group.querySelector('[data-group-all]');
              all.checked = on === items.length && on > 0;
              all.indeterminate = on > 0 && on < items.length;
              group.querySelector('[data-group-count]').textContent = `${on} of ${items.length} ticked`;
            };
            root.addEventListener('change', (e) => {
              const group = e.target.closest('[data-group]');
              if (!group) return;
              if (e.target.matches('[data-group-all]')) {
                group.querySelectorAll('[data-group-item]').forEach((i) => { i.checked = e.target.checked; });
              }
              sync(group);
            });
            root.querySelectorAll('[data-group]').forEach(sync);
          })();
        </script>
        @break

      @case('image')
      @case('images')
        {{-- Media library: upload from the device or pick a photo already on the server --}}
        @include('admin.partials.media-picker', ['name' => $name, 'label' => $field->label, 'value' => $value, 'multiple' => $field->type === 'images'])
        @break

      @default
        <input id="f-{{ $name }}" name="{{ $name }}" type="{{ $field->type }}" class="field {{ $invalid }}"
               @if ($field->type === 'number') step="{{ $field->options['step'] ?? '1' }}" @endif
               @if ($field->type !== 'password') value="{{ $value }}" @endif
               @if ($field->type === 'password') autocomplete="new-password" @endif
               @if ($field->rtl) dir="rtl" lang="ar" @endif
               @readonly($readonly)>
    @endswitch
  @endif

  @if ($error)
    <p class="err show">{{ $error }}</p>
  @elseif ($field->help && $field->type !== 'heading')
    <p class="text-xs text-muted mt-1.5">{{ $field->help }}</p>
  @endif
</div>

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
        {{-- Field::checkboxGroups(): a search box, then one folding box per group (e.g. a cruise and its sailings).
             The group's own box ({groupName}[], sent) stands for all of it, later items included: its items are then
             ticked and locked (inert; the resource drops them). Boxes with something ticked start open. --}}
        @php
          $picked = array_map('strval', (array) $value);
          $groupPicked = array_map('strval', (array) old($field->groupName, $record?->getAttribute($field->groupName) ?? []));
        @endphp
        <div class="mt-1" data-checkbox-groups>
          @if (count($field->options) > 1)
            <input type="search" class="field mb-3" placeholder="Search a cruise or sailing code…" aria-label="Search {{ strtolower($field->label) }}" data-group-search>
          @endif
          <div class="grid gap-2">
            @forelse ($field->options as $group)
              @php
                $groupOn = in_array((string) $group['value'], $groupPicked, true);
                $someOn = collect(array_keys($group['items']))->contains(fn ($v) => in_array((string) $v, $picked, true));
              @endphp
              <details class="group rounded-xl border border-line" data-group data-search="{{ mb_strtolower($group['label'].' '.implode(' ', $group['items'])) }}" @if ($groupOn || $someOn) open @endif>
                <summary class="list-none flex flex-wrap items-center justify-between gap-2 px-3 sm:px-4 py-3 cursor-pointer">
                  <span class="flex items-center gap-2 font-bold"><i data-icon="chevron-down" class="w-4 h-4 text-muted transition -rotate-90 group-open:rotate-0"></i> {{ $group['label'] }}</span>
                  <span class="text-xs font-semibold text-muted" data-group-count></span>
                </summary>
                <div class="px-3 sm:px-4 pb-4 border-t border-line pt-3">
                  <label class="inline-flex items-center gap-2 cursor-pointer text-sm font-semibold">
                    <input type="checkbox" name="{{ $field->groupName }}[]" value="{{ $group['value'] }}" class="check" data-group-all @checked($groupOn)> {{ $group['all'] }}
                  </label>
                  @if ($group['items'])
                    <div class="mt-3 grid sm:grid-cols-2 lg:grid-cols-3 gap-x-5 gap-y-2 transition" data-group-items>
                      @foreach ($group['items'] as $optValue => $optLabel)
                        <label class="flex items-center gap-2 cursor-pointer text-sm">
                          <input type="checkbox" name="{{ $name }}[]" value="{{ $optValue }}" class="check" data-group-item @checked($groupOn || in_array((string) $optValue, $picked, true))> {{ $optLabel }}
                        </label>
                      @endforeach
                    </div>
                  @else
                    <p class="mt-2 text-sm text-muted">No sailings yet.</p>
                  @endif
                </div>
              </details>
            @empty
              <p class="text-sm text-muted">Nothing to choose yet.</p>
            @endforelse
            <p class="hidden text-sm text-muted" data-group-none>Nothing matches.</p>
          </div>
        </div>
        <script>
          (() => {
            const root = document.currentScript.previousElementSibling;
            const groups = [...root.querySelectorAll('[data-group]')];
            const sync = (group) => {
              const all = group.querySelector('[data-group-all]');
              const items = [...group.querySelectorAll('[data-group-item]')];
              const box = group.querySelector('[data-group-items]');
              // The whole group: its items ticked and locked (still sent; the resource drops them)
              if (all.checked) items.forEach((i) => { i.checked = true; });
              if (box) { box.inert = all.checked; box.classList.toggle('opacity-50', all.checked); }
              const on = items.filter((i) => i.checked).length;
              group.querySelector('[data-group-count]').textContent = all.checked
                ? 'All sailings, new ones too'
                : (items.length ? `${on} of ${items.length} ticked` : 'No sailings yet');
            };
            root.addEventListener('change', (e) => {
              const group = e.target.closest('[data-group]');
              if (!group) return;
              // Unticking the whole group: back to choosing its items one by one, none ticked
              if (e.target.matches('[data-group-all]') && !e.target.checked) {
                group.querySelectorAll('[data-group-item]').forEach((i) => { i.checked = false; });
              }
              sync(group);
            });
            const search = root.querySelector('[data-group-search]');
            search?.addEventListener('input', () => {
              const q = search.value.trim().toLowerCase();
              let shown = 0;
              groups.forEach((g) => {
                const hit = !q || g.dataset.search.includes(q);
                g.hidden = !hit;
                if (hit) shown++;
                if (q && hit) g.open = true;
              });
              root.querySelector('[data-group-none]').classList.toggle('hidden', shown > 0);
            });
            // The search box isn't a form value: Enter must not submit the form
            search?.addEventListener('keydown', (e) => { if (e.key === 'Enter') e.preventDefault(); });
            groups.forEach(sync);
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

<?php

namespace App\Admin;

use App\Support\MediaLibrary;
use Closure;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;

/**
 * One form field of an admin resource. Knows how to render (type), validate (rules)
 * and turn request input into a model value (value()).
 */
final class Field
{
    /** @var array|Closure(?Model): array */
    public array|Closure $rules = [];

    public array $options = [];

    public ?string $help = null;

    public bool $onIndex = false;

    public bool $wide = false;

    public bool $readonlyOnEdit = false;

    /** Shown as an index column only, never in the form. */
    public bool $indexOnly = false;

    /** Value shown when creating a new record. */
    public mixed $default = null;

    /** Has an Arabic twin field "{name}_ar" (see arabicTwin()). */
    public bool $arabic = false;

    /** Right-to-left input (the Arabic twin). */
    public bool $rtl = false;

    /** Date and time fields: the timezone the admin types in (e.g. Africa/Cairo); saved in the app's timezone. */
    public ?string $timezone = null;

    /**
     * Shown only while another field has one of these values, e.g. ['target', ['age']] (admin form script in
     * admin/resources/form.blade.php). Hidden fields aren't sent, so they save empty.
     *
     * @var array{0: string, 1: list<string>}|null
     */
    public ?array $showWhen = null;

    /**
     * In the form only, never saved on the model (a section heading, or a switch that shows other fields). The
     * closure gives its value when editing a record.
     */
    public bool $virtual = false;

    public ?Closure $virtualValue = null;

    /**
     * Editable right in the index table: a number box saved on its own as soon as it changes (no page reload),
     * through ResourceController::inline() with this field's rules. Number fields only.
     */
    public bool $inline = false;

    /** @var (Closure(Model): bool)|null Rows that get the inline box (see inline()); null: every row. */
    public ?Closure $inlineWhen = null;

    /** Blade partial drawing this field's index cell (gets $record, $field, $value), e.g. a badge with a button. */
    public ?string $cell = null;

    /**
     * checkboxGroups(): the input name of the groups' own tick boxes (e.g. "cruise_ids"), sent with the form. A ticked
     * group stands for all of it, later items included: its items are ticked and locked (so not sent).
     */
    public ?string $groupName = null;

    private function __construct(public string $name, public string $label, public string $type) {}

    public static function text(string $name, string $label): self
    {
        return new self($name, $label, 'text');
    }

    public static function email(string $name, string $label): self
    {
        return new self($name, $label, 'email');
    }

    public static function number(string $name, string $label, string $step = '1'): self
    {
        return (new self($name, $label, 'number'))->options(['step' => $step]);
    }

    /** A USD amount shown "$1,234.50" on the index (e.g. an agent's commission total); use with ->indexOnly(). */
    public static function money(string $name, string $label): self
    {
        return new self($name, $label, 'money');
    }

    public static function textarea(string $name, string $label): self
    {
        return (new self($name, $label, 'textarea'))->wide();
    }

    /** @param  array<string, string>  $options  value => label */
    public static function select(string $name, string $label, array $options): self
    {
        return (new self($name, $label, 'select'))->options($options);
    }

    public static function checkbox(string $name, string $label): self
    {
        return new self($name, $label, 'checkbox');
    }

    public static function date(string $name, string $label): self
    {
        return new self($name, $label, 'date');
    }

    /**
     * A date and time, typed in $timezone (e.g. Africa/Cairo for promo codes) and saved in the app's timezone, so
     * the moment is the same whatever the server's zone.
     */
    public static function datetime(string $name, string $label, ?string $timezone = null): self
    {
        $field = new self($name, $label, 'datetime-local');
        $field->timezone = $timezone;

        return $field;
    }

    /** A time of day "HH:MM" (stored as typed). */
    public static function time(string $name, string $label): self
    {
        return new self($name, $label, 'time');
    }

    /** JSON list edited as one item per line (features, highlights, route, story paragraphs). */
    public static function lines(string $name, string $label): self
    {
        return (new self($name, $label, 'lines'))->wide();
    }

    /** Several fixed choices stored as a JSON list (cruise tags). */
    public static function checkboxes(string $name, string $label, array $options): self
    {
        return (new self($name, $label, 'checkboxes'))->options($options)->wide();
    }

    /**
     * Tick boxes in groups, e.g. sailings under their cruise, with a search box; each group folds and has its own
     * tick box ({groupName}[], see groupName()). Items are stored as a JSON list like checkboxes(); the group boxes
     * are read by the resource. $groups: list of ['value' => group value, 'label' => heading, 'all' => group box label,
     * 'items' => [value => label]].
     */
    public static function checkboxGroups(string $name, string $label, array $groups, string $groupName): self
    {
        $field = (new self($name, $label, 'checkbox-groups'))->options($groups)->wide();
        $field->groupName = $groupName;

        return $field;
    }

    /** checkboxGroups(): every item value of every group. */
    public function groupItemValues(): array
    {
        return collect($this->options)->flatMap(fn (array $g) => array_keys($g['items']))->map(fn ($v) => (string) $v)->all();
    }

    /** checkboxGroups(): every group value. */
    public function groupValues(): array
    {
        return collect($this->options)->pluck('value')->map(fn ($v) => (string) $v)->all();
    }

    /** One photo, picked from the media library or uploaded; stores a path under public/ or a photo URL. */
    public static function image(string $name, string $label): self
    {
        return new self($name, $label, 'image');
    }

    /** Ordered gallery of photos from the media library or uploads; stores a list of paths / photo URLs. */
    public static function images(string $name, string $label): self
    {
        return (new self($name, $label, 'images'))->wide();
    }

    /** Left empty on edit = keep the current password. */
    public static function password(string $name, string $label): self
    {
        return new self($name, $label, 'password');
    }

    /** A section heading across the form, with an optional line under it. */
    public static function heading(string $label, ?string $help = null): self
    {
        $field = (new self('_heading_'.md5($label), $label, 'heading'))->wide();
        $field->virtual = true;
        $field->help = $help;

        return $field;
    }

    /** Show this field only while $field has one of $values ("1" for a ticked checkbox). */
    public function showWhen(string $field, string ...$values): self
    {
        $this->showWhen = [$field, $values];

        return $this;
    }

    /** Form only (see $virtual): $value(?Model) gives what it shows when editing. */
    public function virtual(?Closure $value = null): self
    {
        $this->virtual = true;
        $this->virtualValue = $value;

        return $this;
    }

    public function rules(array|Closure $rules): self
    {
        $this->rules = $rules;

        return $this;
    }

    public function options(array $options): self
    {
        $this->options = $options;

        return $this;
    }

    public function default(mixed $value): self
    {
        $this->default = $value;

        return $this;
    }

    public function help(string $help): self
    {
        $this->help = $help;

        return $this;
    }

    public function index(): self
    {
        $this->onIndex = true;

        return $this;
    }

    /**
     * Index column with a number box that saves itself (see $inline). $when(Model): only rows where it gives true get
     * the box (and may be saved inline); the other rows show "—".
     */
    public function inline(?Closure $when = null): self
    {
        $this->onIndex = true;
        $this->inline = true;
        $this->inlineWhen = $when;

        return $this;
    }

    /** Does this record's row get the inline box? */
    public function inlineFor(Model $record): bool
    {
        return $this->inline && (! $this->inlineWhen || ($this->inlineWhen)($record));
    }

    /** Index cell drawn by this Blade partial instead of the plain value (see $cell). */
    public function cell(string $view): self
    {
        $this->cell = $view;

        return $this;
    }

    public function wide(): self
    {
        $this->wide = true;

        return $this;
    }

    public function indexOnly(): self
    {
        $this->onIndex = true;
        $this->indexOnly = true;

        return $this;
    }

    public function readonlyOnEdit(): self
    {
        $this->readonlyOnEdit = true;

        return $this;
    }

    /** Also edit the Arabic version of this text ({name}_ar column). */
    public function arabic(): self
    {
        $this->arabic = true;

        return $this;
    }

    /**
     * The Arabic field shown right after this one: same type and length limit, optional
     * (an empty Arabic value shows the English text on the website), right-to-left.
     */
    public function arabicTwin(): self
    {
        $twin = new self($this->name.'_ar', $this->label.' (عربي)', $this->type);
        $rules = $this->rules instanceof Closure ? ['string'] : $this->rules;
        $twin->rules = array_values(array_unique(['nullable', ...array_filter($rules, fn ($r) => ! in_array($r, ['required', 'nullable'], true))]));
        $twin->options = $this->options;
        $twin->wide = $this->wide;
        $twin->rtl = true;
        $twin->showWhen = $this->showWhen;
        $twin->help = 'Leave empty to show the English text.';

        return $twin;
    }

    public function resolveRules(?Model $record): array
    {
        $rules = $this->rules instanceof Closure ? ($this->rules)($record) : $this->rules;

        // Photo fields also take direct uploads ({name}_upload), saved to the media library by Resource::fill()
        $photo = ['image', 'mimes:jpg,jpeg,png,webp', 'max:'.intdiv(MediaLibrary::maxUploadBytes(), 1024)];
        // A media library pick: an image file under public/ or a photo URL (see MediaLibrary)
        $pick = function (string $attribute, mixed $value, Closure $fail) {
            if (! MediaLibrary::isValid($value)) {
                $fail('That photo is no longer in the media library. Choose another one.');
            }
        };

        return match ($this->type) {
            'heading' => [],
            'images' => [
                $this->name => ['nullable', 'array'], $this->name.'.*' => ['nullable', 'string', $pick],
                $this->name.'_upload' => ['nullable', 'array', 'max:12'], $this->name.'_upload.*' => $photo,
            ],
            'checkboxes' => [$this->name => ['nullable', 'array'], $this->name.'.*' => ['string', 'in:'.implode(',', array_keys($this->options))]],
            'checkbox-groups' => [
                $this->name => ['nullable', 'array'], $this->name.'.*' => ['string', \Illuminate\Validation\Rule::in($this->groupItemValues())],
                $this->groupName => ['nullable', 'array'], $this->groupName.'.*' => ['string', \Illuminate\Validation\Rule::in($this->groupValues())],
            ],
            'image' => [
                // a new upload replaces the picked photo, so the pick may be empty then
                $this->name => array_merge(request()->hasFile($this->name.'_upload') ? ['nullable'] : ($rules ?: ['nullable']), ['string', $pick]),
                $this->name.'_upload' => ['nullable', ...$photo],
            ],
            'checkbox' => [$this->name => ['nullable', 'boolean']],
            default => [$this->name => $rules],
        };
    }

    /**
     * Clear messages for photo uploads PHP rejected (bigger than the server allows) or that are too large.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        if (! in_array($this->type, ['image', 'images'], true)) {
            return [];
        }
        $key = $this->name.'_upload'.($this->type === 'images' ? '.*' : '');
        $tooBig = 'A photo is too large: the limit is '.MediaLibrary::maxUploadLabel().'. Compress it first (e.g. squoosh.app) and try again.';

        return ["{$key}.uploaded" => $tooBig, "{$key}.max" => $tooBig];
    }

    /**
     * Request input → model value.
     */
    public function value(Request $request): mixed
    {
        $raw = $request->input($this->name);

        return match ($this->type) {
            'checkbox' => $request->boolean($this->name),
            // /u: without it \R also matches the byte 0x85, which is inside Arabic letters (e.g. "م" = D9 85)
            'lines' => array_values(array_filter(array_map('trim', preg_split('/\R/u', (string) $raw)), 'strlen')),
            'images' => array_values(array_unique(array_filter((array) $raw))),
            'checkboxes', 'checkbox-groups' => array_values((array) ($raw ?? [])),
            'datetime-local' => ($raw === '' || $raw === null) ? $this->default
                : \Illuminate\Support\Carbon::parse($raw, $this->timezone ?? config('app.timezone'))->setTimezone(config('app.timezone')),
            'time' => ($raw === '' || $raw === null) ? $this->default : substr((string) $raw, 0, 5),
            // Empty input falls back to the field default (e.g. sort_order 0 for NOT NULL columns)
            default => ($raw === '' || $raw === null) ? $this->default : $raw,
        };
    }

    /**
     * Model value → what the form shows.
     */
    public function display(?Model $record): mixed
    {
        $value = $this->virtual
            ? old($this->name, $record && $this->virtualValue ? ($this->virtualValue)($record) : $this->default)
            : old($this->name, $record ? $record->getAttribute($this->name) : $this->default);

        return match ($this->type) {
            'lines' => is_array($value) ? implode("\n", $value) : $value,
            'date' => $value instanceof \DateTimeInterface ? $value->format('Y-m-d') : $value,
            'datetime-local' => $value instanceof \DateTimeInterface
                ? \Illuminate\Support\Carbon::instance($value)->setTimezone($this->timezone ?? config('app.timezone'))->format('Y-m-d\TH:i') : $value,
            'time' => $value ? substr((string) $value, 0, 5) : $value,
            'password' => null,
            default => $value instanceof \BackedEnum ? $value->value : $value,
        };
    }
}

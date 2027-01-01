<?php

namespace App\Http\Requests;

use App\Enums\UserRole;
use App\Models\AgentApplication;
use App\Models\User;
use App\Rules\BusinessEmail;
use App\Support\AgentDocuments;
use App\Support\Countries;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Validation\Rule;

/**
 * "Become an agent" application (pages.agents). The mobile number is required, and so are the company's commercial
 * register and tax card (App\Support\AgentDocuments).
 */
class AgentRequest extends PublicFormRequest
{
    protected bool $phoneRequired = true;

    public function rules(): array
    {
        return [
            'company_name' => ['required', 'string', 'max:255'],
            // Where the agency is (ISO code, App\Support\Countries)
            'country' => ['required', 'string', Rule::in(Countries::codes())],
            'contact_name' => ['required', 'string', 'max:255'],
            // "bail": a gmail.com address gets the "company email" message alone, without the database checks
            'email' => ['bail', 'required', 'string', 'email:rfc,strict', 'max:255',
                // TODO: Re-enable after launch/testing — free-email block is off while config agents.business_email_only
                //       is false (see config/agents.php). The rule itself is unchanged.
                ...(config('agents.business_email_only', true) ? [new BusinessEmail] : []),
                function ($attribute, $value, $fail) {
                // Agent accounts are new accounts: an email that already has one (a customer, staff…) can't apply,
                // nor one with an application still open
                $email = strtolower(trim((string) $value));
                if (User::whereRaw('lower(email) = ?', [$email])->exists()) {
                    $fail(__('pages.agents.email_has_account'));
                } elseif (AgentApplication::open()->whereRaw('lower(email) = ?', [$email])->exists()) {
                    $fail(__('pages.agents.email_already_applied'));
                } elseif (self::domainIsFull(BusinessEmail::domainOf($email))) {
                    // TODO: Re-enable after launch/testing — never hit while config agents.max_per_domain is 0
                    $fail(__('pages.agents.domain_taken'));
                }
            }],
            ...$this->phoneRules(),
            ...AgentDocuments::rules(),
        ];
    }

    public function messages(): array
    {
        return parent::messages() + AgentDocuments::messages();
    }

    /** The application's own fields: the files are kept apart (documents(), AgentDocuments::save()). */
    public function toSave(): array
    {
        return Arr::except(parent::toSave(), AgentDocuments::names());
    }

    /** @return array<string, UploadedFile> the checked files, by field name */
    public function documents(): array
    {
        return $this->safe()->only(AgentDocuments::names());
    }

    /**
     * The company domain already has its agents (config agents.max_per_domain; 0 = off, temporarily): agent accounts and
     * applications still open both count, so ali@company.com can't apply while ahmed@company.com is an agent or waiting.
     * A rejected application frees the domain again.
     */
    public static function domainIsFull(?string $domain): bool
    {
        $max = (int) config('agents.max_per_domain', 1);
        if ($domain === null || $max < 1) {
            return false;
        }

        // "%@company.com", with LIKE's own wildcards taken literally ("!" escapes the same on MySQL and SQLite)
        $pattern = '%@'.preg_replace('/[!%_]/', '!$0', $domain);
        $sql = "lower(email) like ? escape '!'";
        $taken = User::where('role', UserRole::Agent)->whereRaw($sql, [$pattern])->count()
            + AgentApplication::open()->whereRaw($sql, [$pattern])->count();

        return $taken >= $max;
    }

    public function attributes(): array
    {
        return collect(['company_name', 'country', 'contact_name', 'email', 'phone'])
            ->mapWithKeys(fn ($field) => [$field => __("pages.agents.fields.$field")])
            ->all();
    }
}

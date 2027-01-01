<?php

namespace Tests\Feature;

use App\Enums\AgentRequestStatus;
use App\Http\Requests\AgentRequest;
use App\Models\AgentApplication;
use App\Models\HomeSection;
use App\Models\User;
use App\Notifications\ResetPassword;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithAgentDocuments;
use Tests\TestCase;

class AgentRequestsTest extends TestCase
{
    use RefreshDatabase, WithAgentDocuments;

    protected $seed = true;

    private array $valid = [
        'company_name' => 'Red Sea Travel',
        'country' => 'SA',
        'contact_name' => 'Omar Saleh',
        'email' => 'omar@redseatravel.example',
        'dial' => '+966',
        'phone' => '501 234 567',
    ];

    /** The form as sent, with the commercial register and the tax card (AgentDocumentsTest checks those). */
    private function apply(array $data): TestResponse
    {
        return $this->post('/agents', $data + $this->documents());
    }

    private function admin(): User
    {
        return User::where('email', 'admin@safercruise.test')->firstOrFail();
    }

    public function test_agents_page_shows_its_sections_and_the_form_in_both_languages(): void
    {
        $this->get('/agents')->assertSee('name="country"', false)->assertSee('Choose your country')->assertSee('>Egypt</option>', false);
        $this->get('/agents')->assertOk()
            ->assertSee('Become our agent')->assertSee('Benefits of joining the program')->assertSee('Exclusive discounts')
            ->assertSee('name="'.AgentRequest::HONEYPOT.'"', false);

        $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar')->get('/agents')->assertOk()
            ->assertSee('كن وكيلنا')->assertSee('اسم الشركة')
            // The agency's country, named in Arabic, Egypt and the Gulf first
            ->assertSee('اختر دولتك')->assertSeeInOrder(['<option value="EG"', 'مصر', '<option value="SA"', '<option value="OM"', '<option value="AF"', 'أفغانستان'], false);

        // Mobile number with the site's flag + country-code widget, as on the booking form
        $this->get('/agents')->assertSee('name="dial"', false)->assertSee('data-phone-field', false)
            ->assertSee('intlTelInput.min.js', false)->assertSee('assets/js/phone-fields.js', false);
    }

    public function test_page_texts_are_edited_in_the_admin(): void
    {
        $this->actingAs($this->admin(), 'admin')
            ->get(route('admin.pages.index'))->assertOk()->assertSee('Become an agent');

        $this->put(route('admin.pages.update', ['agents', 'vision']), [
            'title' => 'Where we are heading', 'title_ar' => 'إلى أين نتجه',
            'body' => 'Partnerships that last.', 'is_visible' => 1,
        ])->assertRedirect();

        $this->assertSame('Where we are heading', HomeSection::where(['page' => 'agents', 'key' => 'vision'])->sole()->title);
        $this->get('/agents')->assertSee('Where we are heading')->assertSee('Partnerships that last.');
    }

    public function test_an_application_is_saved_as_pending(): void
    {
        // A status sent with the form is ignored
        $this->apply($this->valid + ['status' => 'accepted'])->assertRedirect(route('agents').'#apply')->assertSessionHas('agent_sent');

        $application = AgentApplication::sole();
        $this->assertSame('Red Sea Travel', $application->company_name);
        $this->assertSame(AgentRequestStatus::Pending, $application->status);
        $this->assertSame('+966 501234567', $application->full_phone);
        $this->assertSame('SA', $application->country);
        // The message is in the form's place (it also waits in the page's <template>, for the form sent in the background)
        $this->get('/agents')->assertSee('your application has been received')->assertDontSee('name="company_name"', false);

        // Seen in Admin → Agents → Agent requests
        $this->actingAs($this->admin(), 'admin')->get(route('admin.agent-requests.index'))->assertSee('Saudi Arabia');
        $this->get(route('admin.agent-requests.show', $application))->assertSee('Country')->assertSee('Saudi Arabia');
    }

    public function test_the_country_is_required_and_from_the_list(): void
    {
        $this->apply(['country' => ''] + $this->valid)->assertSessionHasErrors('country');
        $this->apply(['country' => 'Egypt'] + $this->valid)->assertSessionHasErrors('country');
        $this->apply(['country' => 'eg'] + $this->valid)->assertSessionHasErrors('country');
        $this->assertSame(0, AgentApplication::count());
    }

    public function test_invalid_applications_are_rejected(): void
    {
        $this->apply(['company_name' => '', 'contact_name' => str_repeat('a', 256), 'email' => 'nope', 'dial' => '+966', 'phone' => 'call me'])
            ->assertSessionHasErrors(['company_name', 'contact_name', 'email', 'phone']);
        $this->apply(['phone' => str_repeat('1', 21)] + $this->valid)->assertSessionHasErrors('phone');
        $this->apply(['phone' => ''] + $this->valid)->assertSessionHasErrors(['phone' => __('site.booking.errors.phone_required')]);
        $this->apply(['phone' => '12345'] + $this->valid)->assertSessionHasErrors(['phone' => __('site.booking.errors.phone_sa')]);
        $this->apply(['dial' => ''] + $this->valid)->assertSessionHasErrors('dial');

        $this->assertSame(0, AgentApplication::count());
    }

    public function test_bots_that_fill_the_honeypot_get_nothing_saved(): void
    {
        $this->apply($this->valid + [AgentRequest::HONEYPOT => 'https://spam.example'])
            ->assertRedirect()->assertSessionHas('agent_sent');

        $this->assertSame(0, AgentApplication::count());
    }

    public function test_applying_is_rate_limited(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->apply($this->valid)->assertRedirect();
        }
        $this->apply($this->valid)->assertStatus(429);
    }

    public function test_admin_lists_filters_and_updates_applications(): void
    {
        $first = AgentApplication::create($this->valid);
        $this->travel(1)->minutes();
        $second = AgentApplication::create(['company_name' => 'Hijaz Tours'] + $this->valid);
        $this->actingAs($this->admin(), 'admin');

        $this->get(route('admin.agent-requests.index'))->assertOk()
            ->assertSeeInOrder(['Hijaz Tours', 'Red Sea Travel'])->assertSee('Pending (2)');

        $this->get(route('admin.agent-requests.show', $first))->assertOk()->assertSee('omar@redseatravel.example');
        $this->patch(route('admin.agent-requests.update', $first), ['status' => 'reviewing'])->assertRedirect();
        $this->assertSame(AgentRequestStatus::Reviewing, $first->fresh()->status);
        // Accepting is the Approve button (AgentAccountsTest), not the status form
        $this->patch(route('admin.agent-requests.update', $first), ['status' => 'accepted'])->assertSessionHasErrors('status');

        $this->get(route('admin.agent-requests.index', ['status' => 'reviewing']))->assertSee('Red Sea Travel')->assertDontSee('Hijaz Tours');
        $this->patch(route('admin.agent-requests.update', $second), ['status' => 'approved'])->assertSessionHasErrors('status');
    }

    public function test_sellers_cannot_see_agent_requests(): void
    {
        $application = AgentApplication::create($this->valid);
        $this->actingAs(User::where('email', 'seller@safercruise.test')->firstOrFail(), 'admin');

        $this->get(route('admin.agent-requests.index'))->assertForbidden();
        $this->get(route('admin.agent-requests.show', $application))->assertForbidden();
        $this->patch(route('admin.agent-requests.update', $application), ['status' => 'accepted'])->assertForbidden();
    }
    /** Step 66: an application with its status and received date. */
    private function applied(string $company, string $contact, string $email, string $country, string $phone, AgentRequestStatus $status, string $date): AgentApplication
    {
        $a = new AgentApplication(['company_name' => $company, 'contact_name' => $contact, 'email' => $email, 'country' => $country, 'phone_dial' => $country === 'EG' ? '+20' : '+966', 'phone' => $phone]);
        $a->status = $status;
        $a->created_at = $date;
        $a->save();

        return $a;
    }

    public function test_requests_are_searched_filtered_and_sorted(): void
    {
        AgentApplication::query()->delete();
        $this->applied('Nile Star Tours', 'Mona Adel', 'mona@nilestar.example', 'EG', '1001234567', AgentRequestStatus::Accepted, '2026-12-01 10:00');
        $this->applied('سفريات الخليج', 'Khaled Omar', 'khaled@gulf.example', 'SA', '501234567', AgentRequestStatus::Pending, '2026-12-05 10:00');
        $this->applied('Alpha Holidays', 'Sara Nabil', 'sara@alpha.example', 'EG', '1229876543', AgentRequestStatus::Rejected, '2026-12-10 10:00');
        $admin = $this->actingAs($this->admin(), 'admin');
        $index = fn (array $q = []) => $admin->get(route('admin.agent-requests.index', $q))->assertOk();

        // The bar: search, the countries the requests are from, sort; newest first by default
        $index()->assertSee('name="q"', false)->assertSee('Company, contact name, email or mobile')
            ->assertSee('<option value="EG"', false)->assertSee('<option value="SA"', false)->assertDontSee('<option value="AE"', false)
            ->assertSeeInOrder(['Alpha Holidays', 'سفريات الخليج', 'Nile Star Tours'])->assertDontSee('data-clear-search', false);

        // Company (English or Arabic), contact name, email, mobile however it is typed
        $index(['q' => 'nile'])->assertSee('Nile Star Tours')->assertDontSee('Alpha Holidays')->assertSee('1 request matches')->assertSee('data-clear-search', false);
        $index(['q' => 'الخليج'])->assertSee('سفريات الخليج')->assertDontSee('Nile Star Tours');
        $index(['q' => 'Sara'])->assertSee('Alpha Holidays')->assertDontSee('Nile Star Tours');
        $index(['q' => 'KHALED@GULF'])->assertSee('سفريات الخليج')->assertDontSee('Alpha Holidays');
        foreach (['+20 100 123 4567', '01001234567', '201001234567', '1234567'] as $number) {
            $index(['q' => $number])->assertSee('Nile Star Tours')->assertDontSee('Alpha Holidays');
        }
        $index(['q' => 'nobody here'])->assertSee('No applications match your search')->assertSee('No requests match');

        // Country, sort, and the status tabs keep them (with counts of what matches)
        $index(['country' => 'EG'])->assertSee('Nile Star Tours')->assertSee('Alpha Holidays')->assertDontSee('سفريات الخليج')
            ->assertSee('All (2)')->assertSee('Accepted (1)')->assertSee('Pending (0)')
            ->assertSee(e(route('admin.agent-requests.index', ['status' => 'accepted', 'country' => 'EG'])), false);
        $index(['sort' => 'oldest'])->assertSeeInOrder(['Nile Star Tours', 'سفريات الخليج', 'Alpha Holidays']);
        $index(['sort' => 'company'])->assertSeeInOrder(['Alpha Holidays', 'Nile Star Tours', 'سفريات الخليج']);
        $index(['status' => 'accepted', 'country' => 'EG', 'sort' => 'company'])->assertSee('Nile Star Tours')->assertDontSee('Alpha Holidays')
            ->assertSee('name="status" value="accepted"', false); // the form keeps the tab
        $index(['sort' => 'nonsense', 'country' => 'zz'])->assertOk();

        // Pages carry the search
        foreach (range(1, 16) as $i) {
            $this->applied("Nile Branch $i", 'Mona Adel', "branch$i@nilestar.example", 'EG', '1000000'.str_pad((string) $i, 3, '0', STR_PAD_LEFT), AgentRequestStatus::Pending, '2026-11-01 10:00');
        }
        $index(['q' => 'nile', 'sort' => 'company'])->assertSee('17 requests match')
            ->assertSee(e(route('admin.agent-requests.index', ['q' => 'nile', 'sort' => 'company', 'page' => 2])), false);
    }

    public function test_an_accepted_agent_gets_a_password_reset_link(): void
    {
        Notification::fake();
        $agent = User::factory()->create(['email' => 'mona@nilestar.example', 'password' => 'old-pass-123']);
        $agent->forceFill(['role' => \App\Enums\UserRole::Agent])->save();
        $application = $this->applied('Nile Star Tours', 'Mona Adel', 'mona@nilestar.example', 'EG', '1001234567', AgentRequestStatus::Accepted, '2026-12-01 10:00');
        $application->user()->associate($agent)->save();
        $oldHash = $agent->fresh()->password;

        $this->actingAs($this->admin(), 'admin')->get(route('admin.agent-requests.show', $application))->assertOk()
            ->assertSee('Send password reset link')->assertSee('Send new password')
            ->assertSee(route('admin.agent-requests.reset-link', $application), false);

        $this->post(route('admin.agent-requests.reset-link', $application), ['lang' => 'ar'])
            ->assertSessionHas('status', 'A password reset link was emailed to mona@nilestar.example. It arrives within a few minutes and works for 60 minutes.');
        Notification::assertSentTo($agent, ResetPassword::class, fn (ResetPassword $n) => $n->locale === 'ar');
        $this->assertSame($oldHash, $agent->fresh()->password); // the current password still works
        $this->assertDatabaseHas('password_reset_tokens', ['email' => 'mona@nilestar.example']);

        // Once a minute per agent
        $this->post(route('admin.agent-requests.reset-link', $application), ['lang' => 'en'])->assertSessionHas('error');
        Notification::assertSentToTimes($agent, ResetPassword::class, 1);

        // A language is required; an application without an agent account gets no link
        $this->post(route('admin.agent-requests.reset-link', $application), ['lang' => 'fr'])->assertSessionHasErrors('lang');
        $pending = $this->applied('Alpha Holidays', 'Sara Nabil', 'sara@alpha.example', 'EG', '1229876543', AgentRequestStatus::Pending, '2026-12-10 10:00');
        $this->get(route('admin.agent-requests.show', $pending))->assertDontSee('Send password reset link');
        $this->post(route('admin.agent-requests.reset-link', $pending), ['lang' => 'en'])->assertSessionHas('error', 'This application has no agent account.');

        // Supervisors can't
        $this->actingAs(User::where('email', 'supervisor@safercruise.test')->firstOrFail(), 'admin')
            ->post(route('admin.agent-requests.reset-link', $application), ['lang' => 'en'])->assertForbidden();
    }
}

<?php

namespace Tests\Feature;

use App\Enums\AgentRequestStatus;
use App\Enums\UserRole;
use App\Http\Requests\AgentRequest;
use App\Models\AgentApplication;
use App\Models\SiteSetting;
use App\Models\User;
use App\Notifications\AgentApproved;
use App\Services\Assistant\Assistant;
use App\Support\AgentDocuments;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Routing\Middleware\ThrottleRequests;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Concerns\WithAgentDocuments;
use Tests\TestCase;

/**
 * An agent's commercial register and tax card (App\Support\AgentDocuments): required with the application, kept
 * private, needed to approve it, and opened only by admins and by the agent they belong to. Agents from before have
 * none and keep working as they did.
 */
class AgentDocumentsTest extends TestCase
{
    use RefreshDatabase, WithAgentDocuments;

    protected $seed = true;

    private const FORM = ['company_name' => 'Red Sea Travel', 'country' => 'SA', 'contact_name' => 'Omar Saleh', 'email' => 'omar@redsea.example', 'dial' => '+966', 'phone' => '501 234 567'];

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-12-29 10:00:00');
        $this->withoutMiddleware(ThrottleRequests::class); // more than the form's 5 posts a minute
        Notification::fake();
    }

    private function staff(string $email = 'admin@safercruise.test'): User
    {
        return User::where('email', $email)->sole();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->staff(), 'admin');
    }

    private function inArabic(): static
    {
        return $this->withCredentials()->withUnencryptedCookie('sc_lang', 'ar');
    }

    private function application(string $email = 'omar@redsea.example', string $company = 'Red Sea Travel'): AgentApplication
    {
        return AgentApplication::create(['company_name' => $company, 'country' => 'SA', 'contact_name' => 'Omar Saleh', 'email' => $email, 'phone_dial' => '+966', 'phone' => '501234567']);
    }

    /** An agent from before the documents were asked for. */
    private function agent(string $email = 'old@agency.example', string $company = 'Old Agency'): User
    {
        $agent = User::factory()->create(['email' => $email, 'company_name' => $company, 'password' => 'secret123']);
        $agent->forceFill(['role' => UserRole::Agent])->save();

        return $agent;
    }

    private function approve(AgentApplication $application): TestResponse
    {
        return $this->asAdmin()->post(route('admin.agent-requests.approve', $application));
    }

    // ---- "Become an agent"

    public function test_the_form_asks_for_both_files_in_both_languages(): void
    {
        $this->get('/agents')->assertOk()
            ->assertSee('enctype="multipart/form-data"', false)
            ->assertSeeInOrder(['Commercial register', 'name="commercial_register" type="file" accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"', ' required ', 'Tax card', 'name="tax_card" type="file"', ' required '], false)
            ->assertSee("PDF, JPG or PNG, up to 5\u{00A0}MB")
            ->assertSee('data-max-bytes="'.(5 * 1024 ** 2).'"', false);

        $this->inArabic()->get('/agents')->assertOk()->assertSee('dir="rtl"', false)
            ->assertSeeInOrder(['السجل التجاري', 'name="commercial_register"', 'البطاقة الضريبية', 'name="tax_card"'], false)
            ->assertSee("PDF أو JPG أو PNG، حتى 5\u{00A0}ميجابايت");
    }

    public function test_an_application_keeps_its_files_on_the_private_disk(): void
    {
        $this->post('/agents', self::FORM + $this->documents())->assertRedirect(route('agents').'#apply')->assertSessionHas('agent_sent');

        $application = AgentApplication::sole();
        // Random names, the type from the content, and nothing of the visitor's own file name
        $this->assertMatchesRegularExpression('#^agent-documents/commercial_register/[A-Za-z0-9]{40}\.pdf$#', $application->commercial_register_path);
        $this->assertMatchesRegularExpression('#^agent-documents/tax_card/[A-Za-z0-9]{40}\.png$#', $application->tax_card_path);
        $this->assertEqualsCanonicalizing([$application->commercial_register_path, $application->tax_card_path], $this->keptFiles());
        $this->assertSame([], $application->missingDocuments());

        // No public address: outside public/, and the disk only serves signed links, which are never made
        $this->assertSame(storage_path('app/private'), config('filesystems.disks.'.AgentDocuments::DISK.'.root'));
        foreach (['/storage/', '/'] as $prefix) {
            $this->assertContains($this->get($prefix.$application->tax_card_path)->status(), [403, 404]);
        }
        // Where they are never leaves with the record
        $this->assertStringNotContainsString('agent-documents', $application->toJson());

        // The form can't point at a file by itself, on the application or anywhere else
        $this->post('/agents', ['email' => 'mona@redsea.example', 'tax_card_path' => '../../.env'] + self::FORM + $this->documents());
        $this->assertStringStartsWith('agent-documents/tax_card/', AgentApplication::where('email', 'mona@redsea.example')->sole()->tax_card_path);
    }

    public function test_sent_in_the_background_it_answers_in_json(): void
    {
        // The page keeps the chosen files this way when a field needs fixing (assets/js/file-fields.js)
        $this->get('/agents')->assertSee('data-keep-files', false)->assertSee('assets/js/file-fields.js', false);
        $json = ['Accept' => 'application/json'];

        $this->post('/agents', ['phone' => '12'] + self::FORM + $this->documents(), $json)->assertStatus(422)->assertJsonValidationErrors('phone')->assertJsonMissingValidationErrors(AgentDocuments::names());
        $this->assertSame([], $this->keptFiles());

        $this->post('/agents', self::FORM + $this->documents(), $json)->assertOk()->assertExactJson(['sent' => true]);
        $this->assertSame(1, AgentApplication::count());
    }

    public function test_both_files_are_required(): void
    {
        $this->post('/agents', self::FORM)->assertSessionHasErrors([
            'commercial_register' => 'Please upload the commercial register (PDF or photo).',
            'tax_card' => 'Please upload the tax card (PDF or photo).',
        ]);
        $this->post('/agents', self::FORM + ['tax_card' => $this->png()])->assertSessionHasErrors('commercial_register')->assertSessionDoesntHaveErrors('tax_card');
        // A text is no file
        $this->post('/agents', self::FORM + ['commercial_register' => 'register.pdf', 'tax_card' => $this->png()])->assertSessionHasErrors(['commercial_register' => 'Please upload the commercial register (PDF or photo).']);

        $this->inArabic()->post('/agents', self::FORM)->assertSessionHasErrors([
            'commercial_register' => 'يرجى رفع ملف السجل التجاري (PDF أو صورة).',
            'tax_card' => 'يرجى رفع ملف البطاقة الضريبية (PDF أو صورة).',
        ]);
        $this->assertSame(0, AgentApplication::count());
        $this->assertSame([], $this->keptFiles());

        // Shown under the fields; a file that was fine has to be chosen again, and the page says so
        $this->from('/agents')->followingRedirects()->post('/agents', self::FORM + ['tax_card' => $this->png()])
            ->assertSee('يرجى رفع ملف السجل التجاري (PDF أو صورة).')->assertSee('يرجى اختيار هذا الملف مرة أخرى');
    }

    public function test_only_pdf_jpg_and_png_whatever_the_name_says(): void
    {
        foreach ([
            $this->upload('register.pdf', "MZ\x90\x00\x03\x00\x00\x00program"),
            $this->upload('register.jpg', '<!DOCTYPE html><html><script>alert(1)</script></html>'),
            $this->upload('register.png', '<?php echo 1;'),
            $this->upload('register.svg', '<svg xmlns="http://www.w3.org/2000/svg"></svg>'),
            $this->upload('register.txt', 'plain text'),
            $this->upload('empty.pdf', ''),
        ] as $file) {
            $this->post('/agents', self::FORM + ['commercial_register' => $file, 'tax_card' => $this->png()])
                ->assertSessionHasErrors(['commercial_register' => 'The commercial register must be a PDF, JPG or PNG file.']);
        }
        $this->inArabic()->post('/agents', self::FORM + ['commercial_register' => $this->pdf(), 'tax_card' => $this->upload('card.png', 'x')])
            ->assertSessionHasErrors(['tax_card' => 'يجب أن يكون ملف البطاقة الضريبية بصيغة PDF أو JPG أو PNG.']);
        $this->assertSame(0, AgentApplication::count());
        $this->assertSame([], $this->keptFiles());

        // The kept file's extension comes from the content: a photo named .pdf is a photo
        $jpeg = "\xFF\xD8\xFF\xE0\x00\x10JFIF\x00\x01\x01\x00\x00\x01\x00\x01\x00\x00\xFF\xD9";
        $this->post('/agents', self::FORM + ['commercial_register' => $this->upload('scan.JPEG', $jpeg), 'tax_card' => $this->png('scan.pdf')])->assertSessionHasNoErrors();
        $this->assertStringEndsWith('.jpg', AgentApplication::sole()->commercial_register_path);
        $this->assertStringEndsWith('.png', AgentApplication::sole()->tax_card_path);
    }

    public function test_five_megabytes_is_the_limit(): void
    {
        $limit = 5 * 1024 ** 2;
        $this->post('/agents', self::FORM + ['commercial_register' => $this->pdf(bytes: $limit + 1), 'tax_card' => $this->png()])
            ->assertSessionHasErrors(['commercial_register' => 'The commercial register file is too large: the limit is 5 MB. Please choose a smaller file.']);
        $this->inArabic()->post('/agents', self::FORM + ['commercial_register' => $this->pdf(), 'tax_card' => $this->pdf(bytes: $limit + 1)])
            ->assertSessionHasErrors(['tax_card' => 'حجم ملف البطاقة الضريبية أكبر من المسموح: الحد الأقصى 5 ميجابايت. يرجى اختيار ملف أصغر.']);
        $this->assertSame([], $this->keptFiles());

        $this->post('/agents', self::FORM + ['commercial_register' => $this->pdf(bytes: $limit), 'tax_card' => $this->png()])->assertSessionHasNoErrors();
        $this->assertSame(1, AgentApplication::count());
    }

    public function test_files_over_phps_own_limit_lead_back_to_the_form_with_a_message(): void
    {
        // What PHP does above post_max_size: an empty form with a huge Content-Length
        $oversized = fn (string $url) => $this->call('POST', $url, [], [], [], ['CONTENT_LENGTH' => PHP_INT_MAX]);
        $application = $this->application();
        $agent = $this->agent();

        $oversized('/agents')->assertRedirect(route('agents', ['files' => 'too-large']).'#apply');
        $oversized('/agent/documents/tax_card')->assertRedirect(route('agent.documents', ['files' => 'too-large']));
        $oversized("/admin/agent-requests/{$application->id}/documents/tax_card")->assertRedirect(route('admin.agent-requests.show', [$application, 'files' => 'too-large']));
        $oversized('/admin/agents')->assertRedirect(route('admin.agents.create', ['files' => 'too-large']));
        $oversized("/admin/agents/{$agent->id}")->assertRedirect(route('admin.agents.edit', [$agent->id, 'files' => 'too-large']));
        // The page's own request gets its 413, not a redirect it would follow
        $this->call('POST', '/agents', [], [], [], ['CONTENT_LENGTH' => PHP_INT_MAX, 'HTTP_ACCEPT' => 'application/json'])->assertStatus(413);

        $line = 'The files are too large to send together';
        $this->get('/agents')->assertDontSee('role="alert">'.$line, false);
        $this->get('/agents?files=too-large')->assertSee('role="alert">'.$line, false);
        $this->actingAs($agent, 'web')->get('/agent/documents?files=too-large')->assertSee('role="alert">'.$line, false);
        $this->asAdmin();
        foreach (["/admin/agent-requests/{$application->id}", '/admin/agents/create', "/admin/agents/{$agent->id}/edit"] as $url) {
            $this->get("$url?files=too-large")->assertOk()->assertSee('role="alert">'.$line, false);
        }
    }

    public function test_bots_and_double_clicks_leave_no_files(): void
    {
        $this->post('/agents', self::FORM + $this->documents() + [AgentRequest::HONEYPOT => 'https://spam.example'])->assertSessionHas('agent_sent');
        $this->assertSame([], $this->keptFiles());

        // The second click's request was checked before the first one was saved (AgentAccountsTest)
        $this->app->afterResolving(AgentRequest::class, fn () => AgentApplication::count() ?: $this->application());
        $this->post('/agents', self::FORM + $this->documents())->assertSessionHasNoErrors()->assertSessionHas('agent_sent');
        $this->assertSame(1, AgentApplication::count());
        $this->assertSame([], $this->keptFiles());
    }

    public function test_an_application_is_never_saved_without_its_files(): void
    {
        // A file where the folder should be: nothing can be written there, as on a full or read-only disk
        Storage::disk('local')->put('agent-documents/tax_card', 'x');

        $this->post('/agents', self::FORM + $this->documents())->assertSessionHasErrors(['tax_card' => 'The tax card could not be saved. Please try again.']);
        $this->assertSame(0, AgentApplication::count());
        $this->assertSame(['agent-documents/tax_card'], $this->keptFiles()); // the register, written first, is gone too
    }

    // ---- Approving

    public function test_an_application_without_both_files_cannot_be_approved(): void
    {
        $application = $this->application();
        $page = route('admin.agent-requests.show', $application);
        $message = 'This agent can\'t be approved before the commercial register and the tax card are uploaded. لا يمكن اعتماد الوكيل قبل رفع السجل التجاري والبطاقة الضريبية';
        $button = '#<button class="btn btn-primary" (disabled)?>\s*<i data-icon="check"[^>]*></i> Approve and send sign-in details#';
        $state = function () use ($page, $button): bool {
            $this->assertSame(1, preg_match($button, $this->asAdmin()->get($page)->assertOk()->getContent(), $m));

            return ! isset($m[1]);
        };

        // None: the page says why and its button is off; the server refuses too
        $this->assertFalse($state());
        $this->get($page)->assertSee('data-approval-blocked', false)
            ->assertSee('This agent can\'t be approved before the commercial register and the tax card are uploaded.')
            ->assertSee('لا يمكن اعتماد الوكيل قبل رفع السجل التجاري والبطاقة الضريبية');
        $this->approve($application)->assertSessionHasErrors(['approve' => $message]);

        // One of the two
        foreach (AgentDocuments::names() as $document) {
            $one = $this->application("$document@redsea.example");
            AgentDocuments::save($one, [$document => $this->pdf()]);
            $this->approve($one)->assertSessionHasErrors(['approve' => $message]);
            $this->assertSame(AgentRequestStatus::Pending, $one->fresh()->status);
        }

        // Both on the record, but one is no longer on the disk
        $this->withDocuments($application);
        $this->assertTrue($state());
        Storage::disk('local')->delete($application->tax_card_path);
        $this->assertFalse($state());
        $this->approve($application)->assertSessionHasErrors(['approve' => $message]);

        $this->assertSame(AgentRequestStatus::Pending, $application->fresh()->status);
        $this->assertSame(0, User::where('role', UserRole::Agent)->where('email', 'like', '%@redsea.example')->count());
        Notification::assertNothingSent();
    }

    public function test_with_both_files_it_is_approved_and_the_account_has_them(): void
    {
        $this->post('/agents', self::FORM + $this->documents());
        $application = AgentApplication::sole();
        $this->asAdmin()->get(route('admin.agent-requests.show', $application))->assertOk()->assertDontSee('data-approval-blocked', false);

        $this->approve($application)->assertSessionHasNoErrors()->assertSessionHas('status');

        $agent = User::where('email', 'omar@redsea.example')->sole();
        $this->assertTrue($agent->isAgent());
        $this->assertSame($application->commercial_register_path, $agent->commercial_register_path);
        $this->assertSame($application->tax_card_path, $agent->tax_card_path);
        $this->assertCount(2, $this->keptFiles());
        Notification::assertSentTo($agent, AgentApproved::class);

        // Shown on the agent's page with preview and download
        $this->get(route('admin.agents.show', $agent))->assertOk()->assertSeeInOrder([
            'Commercial register', 'PDF', route('admin.agents.document', [$agent, 'commercial_register']), 'Preview', 'Download',
            'Tax card', 'PNG', route('admin.agents.document', [$agent, 'tax_card']).'?download=1',
        ], false);
    }

    public function test_an_admin_adds_and_replaces_files_until_the_approval(): void
    {
        $application = $this->application();
        $url = fn (string $document) => route('admin.agent-requests.document.store', [$application, $document]);
        $this->asAdmin();

        $this->get(route('admin.agent-requests.show', $application))->assertSee($url('tax_card'), false);
        $this->post($url('tax_card'), [])->assertSessionHasErrors(['tax_card' => 'Please upload the tax card (PDF or photo).']);
        $this->post($url('tax_card'), ['tax_card' => $this->upload('card.pdf', 'not a pdf')])->assertSessionHasErrors('tax_card');
        $this->post($url('tax_card'), ['tax_card' => $this->png(), 'commercial_register' => $this->pdf()])->assertSessionHas('status', 'Tax card saved.');
        $first = $application->refresh()->tax_card_path;
        $this->assertSame(['commercial_register'], $application->missingDocuments()); // one document at a time, the one in the address

        // Replaced: the old file is gone
        $this->post($url('tax_card'), ['tax_card' => $this->pdf()])->assertSessionHasNoErrors();
        $this->assertSame([$application->refresh()->tax_card_path], $this->keptFiles());
        $this->assertNotSame($first, $application->tax_card_path);

        $this->post($url('commercial_register'), ['commercial_register' => $this->pdf()]);
        $this->approve($application)->assertSessionHas('status');

        // Approved: no fields here any more, and a file sent anyway changes nothing
        $this->get(route('admin.agent-requests.show', $application))->assertDontSee($url('tax_card').'" enctype', false);
        $before = $application->refresh()->tax_card_path;
        $this->post($url('tax_card'), ['tax_card' => $this->png()])->assertSessionHas('error');
        $this->assertSame($before, $application->fresh()->tax_card_path);
        $this->assertCount(2, $this->keptFiles());
    }

    // ---- Who opens them

    public function test_admins_open_the_files_in_the_panel_and_nobody_else_does(): void
    {
        $application = $this->withDocuments($this->application(company: 'سفريات البحر الأحمر'));
        $agent = $this->withDocuments($this->agent());
        $urls = [
            route('admin.agent-requests.document', [$application, 'commercial_register']),
            route('admin.agents.document', [$agent, 'commercial_register']),
        ];

        // Guests and website accounts (the agent too) are sent to the panel's sign-in; supervisors and sellers are refused
        foreach ($urls as $url) {
            $this->get($url)->assertRedirect(route('admin.login'));
            $this->actingAs($agent, 'web')->get($url)->assertRedirect(route('admin.login'));
        }
        auth('web')->logout();
        foreach (['supervisor@safercruise.test', 'seller@safercruise.test'] as $email) {
            $this->actingAs($this->staff($email), 'admin');
            foreach ($urls as $url) {
                $this->get($url)->assertForbidden();
            }
            $this->post(route('admin.agent-requests.document.store', [$application, 'tax_card']), ['tax_card' => $this->png()])->assertForbidden();
        }

        $this->asAdmin();
        $response = $this->get($urls[1])->assertOk()->assertHeader('Content-Type', 'application/pdf')
            ->assertHeader('Content-Disposition', 'inline; filename=commercial-register-old-agency.pdf')->assertHeader('X-Content-Type-Options', 'nosniff');
        $this->assertStringStartsWith('%PDF-1.4', $response->streamedContent());
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));
        $this->assertStringContainsString('private', $response->headers->get('Cache-Control'));
        $this->get($urls[1].'?download=1')->assertOk()->assertHeader('Content-Disposition', 'attachment; filename=commercial-register-old-agency.pdf');
        // A photo can run nothing; an Arabic company name still gives a plain file name
        $photo = $this->get(route('admin.agent-requests.document', [$application, 'tax_card']))->assertOk()
            ->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Security-Policy', 'sandbox');
        $this->assertMatchesRegularExpression('/^inline; filename=tax-card-[a-z0-9-]+\.png$/', $photo->headers->get('Content-Disposition'));

        // Only these two documents, and only of an agent or an application that has them
        $this->get("/admin/agents/{$agent->id}/documents/passport")->assertNotFound();
        $this->get(route('admin.agents.document', [$this->agent('none@agency.example'), 'tax_card']))->assertNotFound();
        $customer = $this->withDocuments(User::where('email', 'reem@example.com')->sole());
        $this->get(route('admin.agents.document', [$customer, 'tax_card']))->assertNotFound();
    }

    public function test_the_super_admins_test_accounts_stay_hidden(): void
    {
        $tester = $this->withDocuments($this->agent('tester@example.com'));
        SiteSetting::updateOrCreate(['key' => Assistant::TESTERS], ['value' => (string) $tester->id]);
        $url = route('admin.agents.document', [$tester, 'tax_card']);

        $this->asAdmin()->get($url)->assertNotFound();
        $dev = User::factory()->create();
        $dev->forceFill(['role' => UserRole::SuperAdmin])->save();
        $this->actingAs($dev, 'admin')->get($url)->assertOk();
    }

    public function test_an_agent_opens_only_their_own_files(): void
    {
        $mine = $this->withDocuments($this->agent('mine@agency.example', 'Mine'));
        $other = $this->agent('other@agency.example', 'Other');
        $url = route('agent.documents.show', 'tax_card');

        $this->get($url)->assertRedirect(route('login'));
        $this->actingAs(User::where('email', 'reem@example.com')->sole(), 'web');
        $this->get($url)->assertForbidden();
        $this->get(route('agent.documents'))->assertForbidden();

        $this->actingAs($mine, 'web')->get(route('agent.documents'))->assertOk()->assertSee('data-uploaded="yes"', false)->assertSee($url, false)->assertDontSee('data-uploaded="no"', false);
        $this->get($url)->assertOk()->assertHeader('Content-Type', 'image/png')->assertHeader('Content-Disposition', 'inline; filename=tax-card-mine.png');
        $this->get($url.'?download=1')->assertHeader('Content-Disposition', 'attachment; filename=tax-card-mine.png');

        // The same address shows another agent only what is theirs: nothing yet
        $this->actingAs($other, 'web')->get($url)->assertNotFound();
    }

    // ---- Agents from before

    public function test_agents_from_before_sign_in_and_work_as_always(): void
    {
        $agent = $this->agent();

        $this->post('/login', ['email' => 'old@agency.example', 'password' => 'secret123'])->assertRedirect(route('agent.dashboard'));
        $this->assertAuthenticatedAs($agent, 'web');
        foreach (['agent.dashboard', 'agent.bookings', 'agent.reports'] as $route) {
            $this->get(route($route))->assertOk();
        }

        // An admin still edits them without being asked for the files
        $this->asAdmin()->get(route('admin.agents.show', $agent))->assertOk()->assertSee('Not uploaded');
        $this->put(route('admin.agents.update', $agent->id), ['first_name' => 'Adel', 'last_name' => 'Agent', 'email' => 'old@agency.example', 'company_name' => 'Old Agency', 'role' => 'agent'])
            ->assertSessionHasNoErrors()->assertSessionHas('status');
        $this->assertSame('Adel', $agent->fresh()->first_name);
        $this->assertTrue($agent->fresh()->isAgent());

        // An application approved back then is left alone too
        $application = $this->application();
        $application->forceFill(['status' => AgentRequestStatus::Accepted, 'user_id' => $agent->id, 'approved_at' => now()->subMonths(6)])->save();
        $this->get(route('admin.agent-requests.show', $application))->assertOk()->assertSee('approved before the documents were asked for')->assertDontSee('data-approval-blocked', false);
        $this->post(route('admin.agent-requests.credentials', $application))->assertSessionHas('status');
    }

    public function test_they_can_add_a_missing_file_in_the_portal_but_not_replace_one(): void
    {
        $agent = $this->agent();
        $store = route('agent.documents.store', 'tax_card');
        $this->actingAs($agent, 'web')->inArabic();

        $this->get(route('agent.dashboard'))->assertSee('مستندات الشركة');
        $this->get(route('agent.documents'))->assertOk()->assertSee('لم يُرفع بعد')->assertSee($store, false);
        $this->post($store, ['tax_card' => $this->upload('card.pdf', 'x')])->assertSessionHasErrors(['tax_card' => 'يجب أن يكون ملف البطاقة الضريبية بصيغة PDF أو JPG أو PNG.']);
        $this->post($store, ['tax_card' => $this->png()])->assertRedirect(route('agent.documents'))->assertSessionHas('status', 'تم رفع البطاقة الضريبية. شكرًا لك.');
        $path = $agent->refresh()->tax_card_path;
        $this->assertSame([$path], $this->keptFiles());

        // What the account was approved on is changed by our team only
        $this->get(route('agent.documents'))->assertDontSee($store.'" enctype', false);
        $this->post($store, ['tax_card' => $this->pdf()])->assertSessionHasErrors(['tax_card' => 'هذا المستند مرفوع بالفعل. لاستبداله، يرجى التواصل مع فريقنا.']);
        $this->assertSame($path, $agent->fresh()->tax_card_path);
        $this->assertSame([$path], $this->keptFiles());

        // Guests and customers have no such page
        $this->actingAs(User::where('email', 'reem@example.com')->sole(), 'web')->post($store, ['tax_card' => $this->png()])->assertForbidden();
        auth('web')->logout();
        $this->post($store, ['tax_card' => $this->png()])->assertRedirect(route('login'));
    }

    // ---- Admin → Agents → New / Edit

    public function test_an_agent_added_in_the_panel_needs_both_files(): void
    {
        $form = ['first_name' => 'Huda', 'last_name' => 'Saad', 'email' => 'huda@agency.example', 'company_name' => 'Huda Trips', 'role' => 'agent', 'password' => 'secret123'];
        $this->asAdmin()->get(route('admin.agents.create'))->assertOk()->assertSee('multipart/form-data')->assertSee('name="commercial_register"', false)->assertSee('name="tax_card"', false);

        $this->post(route('admin.agents.store'), $form)->assertSessionHasErrors(AgentDocuments::names());
        $this->post(route('admin.agents.store'), $form + ['tax_card' => $this->png()])->assertSessionHasErrors('commercial_register');
        $this->assertSame(0, User::where('email', 'huda@agency.example')->count());

        $this->post(route('admin.agents.store'), $form + $this->documents())->assertSessionHasNoErrors();
        $agent = User::where('email', 'huda@agency.example')->sole();
        $this->assertTrue($agent->isAgent());
        $this->assertSame([], $agent->missingDocuments());

        // Edit: nothing chosen keeps them, a new one takes the old one's place
        [$register, $card] = [$agent->commercial_register_path, $agent->tax_card_path];
        $this->put(route('admin.agents.update', $agent->id), $form)->assertSessionHasNoErrors();
        $this->assertSame([$register, $card], [$agent->refresh()->commercial_register_path, $agent->tax_card_path]);
        $this->put(route('admin.agents.update', $agent->id), $form + ['tax_card' => $this->pdf()])->assertSessionHasNoErrors();
        $this->assertSame($register, $agent->refresh()->commercial_register_path);
        $this->assertStringEndsWith('.pdf', $agent->tax_card_path);
        $this->assertEqualsCanonicalizing([$register, $agent->tax_card_path], $this->keptFiles());

        // "Customer" on the same form makes no agent
        $this->post(route('admin.agents.store'), ['email' => 'c@agency.example', 'role' => 'customer'] + $form)->assertSessionHasNoErrors();
        $this->assertSame(UserRole::Customer, User::where('email', 'c@agency.example')->sole()->role);
    }

    public function test_an_application_and_its_account_share_the_files_until_neither_needs_them(): void
    {
        $application = $this->withDocuments($this->application());
        $this->approve($application);
        $agent = $application->refresh()->user;
        [$register, $card] = [$agent->commercial_register_path, $agent->tax_card_path];

        // Replaced on the account: the application keeps what it was approved on
        AgentDocuments::save($agent, ['tax_card' => $this->pdf()]);
        $this->assertEqualsCanonicalizing([$register, $card, $agent->tax_card_path], $this->keptFiles());

        // The application goes: only the file nobody else has goes with it
        $application->delete();
        $this->assertEqualsCanonicalizing([$register, $agent->tax_card_path], $this->keptFiles());

        // The account goes (Admin → Agents → Delete): so do the rest
        $this->asAdmin()->delete(route('admin.agents.destroy', $agent->id))->assertSessionHas('status');
        $this->assertSame([], $this->keptFiles());
    }

    public function test_only_files_of_these_folders_are_ever_deleted(): void
    {
        Storage::disk('local')->put('payment-receipts/slip.pdf', 'x');

        AgentDocuments::discard(['payment-receipts/slip.pdf', null, '']);
        $this->assertSame(['payment-receipts/slip.pdf'], $this->keptFiles());
    }
}

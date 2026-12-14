<?php

namespace Tests\Feature;

use App\Enums\UserRole;
use App\Models\AgentApplication;
use App\Models\ContactMessage;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * layouts/admin shows the flash message (admin.partials.flash) on every page: a page that included it again showed
 * "Saved." twice (contact messages, agent requests, assistant chats and tickets).
 */
class AdminFlashMessagesTest extends TestCase
{
    use RefreshDatabase;

    protected $seed = true;

    public function test_the_flash_message_and_errors_show_once(): void
    {
        $dev = User::factory()->create(['email' => 'dev@safercruise.test']);
        $dev->forceFill(['role' => UserRole::SuperAdmin])->save();
        $request = AgentApplication::create(['company_name' => 'Blue Sea Travel', 'contact_name' => 'Omar', 'email' => 'omar@bluesea.example', 'phone_dial' => '+20', 'phone' => '1012345678']);
        $message = ContactMessage::create(['name' => 'Reem', 'email' => 'reem@example.com', 'message' => 'Hello there, a question.']);
        $this->actingAs($dev, 'admin');

        foreach ([
            route('admin.contact-messages.index'),
            route('admin.contact-messages.show', $message),
            route('admin.agent-requests.index'),
            route('admin.agent-requests.show', $request),
            route('admin.assistant.index'),
            route('admin.assistant-tickets.index'),
        ] as $url) {
            $html = $this->withSession(['status' => 'Flash-status-marker'])->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'Flash-status-marker'), "status shown once on {$url}");

            $html = $this->withSession(['errors' => (new \Illuminate\Support\ViewErrorBag)->put('default', new \Illuminate\Support\MessageBag(['x' => 'Flash-error-marker']))])
                ->get($url)->assertOk()->getContent();
            $this->assertSame(1, substr_count($html, 'Flash-error-marker'), "errors shown once on {$url}");
        }
    }
}

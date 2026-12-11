<?php

namespace Tests\Feature\Contact;

use App\Actions\Contact\SendContactReply;
use App\Filament\Resources\ContactMessages\Pages\ViewContactMessage;
use App\Models\ContactMessage;
use App\Models\ContactReply;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Notifications\ContactReplyMail;
use App\Notifications\TeacherVerificationDecided;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;
use Tests\TestCase;

class ContactReplyTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create(['first_name' => 'Yassine']);
        config(['mail.contact_reply_to' => 'contact@meriz.test']);
    }

    private function message(string $language = 'fr', string $email = 'maria@liceo.example'): ContactMessage
    {
        return ContactMessage::create([
            'email' => $email,
            'topic' => 'enseignement',
            'message' => "Je suis prof.\nMon adresse n’est pas reconnue.",
            'language' => $language,
        ]);
    }

    public function test_the_admin_replies_from_the_message_page(): void
    {
        Notification::fake();
        $message = $this->message();
        $this->actingAs($this->admin);

        Livewire::test(ViewContactMessage::class, ['record' => $message->getRouteKey()])
            ->callAction('reply', data: ['locale' => 'fr', 'body' => "Bonjour,\n\nC’est fait."])
            ->assertHasNoFormErrors();

        $reply = ContactReply::query()->sole();
        $this->assertNotNull($reply->sent_at);
        $this->assertSame($this->admin->id, $reply->admin_id);
        $this->assertSame(ContactMessage::REPLIED, $message->fresh()->status);
        Notification::assertSentOnDemand(ContactReplyMail::class,
            fn (ContactReplyMail $mail, array $channels, AnonymousNotifiable $notifiable) => $notifiable->routes['mail'] === 'maria@liceo.example');
    }

    public function test_the_template_follows_the_language_of_the_site(): void
    {
        $message = $this->message('en', 'maria@liceo.example');
        $this->actingAs($this->admin);

        Livewire::test(ViewContactMessage::class, ['record' => $message->getRouteKey()])
            ->mountAction('reply')
            ->assertSchemaStateSet(['locale' => 'en'], 'mountedActionSchema0')
            ->fillForm(['template' => 'domain_added'], 'mountedActionSchema0')
            ->assertSchemaStateSet(fn (array $state) => [
                'body' => str_contains((string) $state['body'], 'The domain liceo.example is now recognised')
                    && str_contains((string) $state['body'], 'Yassine, for Meriz') ? $state['body'] : 'manque',
            ], 'mountedActionSchema0');
    }

    public function test_the_email_quotes_the_message_and_answers_to_a_real_inbox(): void
    {
        $message = $this->message();
        $reply = $message->replies()->create(['admin_id' => $this->admin->id, 'body' => "Bonjour,\n\nC’est fait.\nYassine", 'locale' => 'fr']);

        $mail = (new ContactReplyMail($reply))->toMail(new AnonymousNotifiable);
        $html = (string) $mail->render();

        $this->assertSame([['contact@meriz.test', null]], $mail->replyTo);
        $this->assertStringContainsString('C’est fait.', $html);
        $this->assertStringContainsString('<blockquote', $html);
        $this->assertStringContainsString('Mon adresse n’est pas reconnue.', $html);
    }

    public function test_a_failed_send_is_kept_and_can_be_retried(): void
    {
        $message = $this->message();
        // Un serveur SMTP qui ne répond pas : port fermé en local.
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '127.0.0.1', 'mail.mailers.smtp.port' => 1]);

        $reply = app(SendContactReply::class)->handle($message, $this->admin, 'Bonjour.', 'fr');

        $this->assertTrue($reply->hasFailed());
        $this->assertStringContainsString('Connection could not be established', (string) $reply->error);
        $this->assertSame(ContactMessage::NEW, $message->fresh()->status);

        Notification::fake();
        $this->actingAs($this->admin);
        Livewire::test(ViewContactMessage::class, ['record' => $message->getRouteKey()])->callAction('retry');

        $reply->refresh();
        $this->assertNotNull($reply->sent_at);
        $this->assertNull($reply->error);
        $this->assertSame(ContactMessage::REPLIED, $message->fresh()->status);
    }

    public function test_handled_then_reopened_keeps_the_reply_state(): void
    {
        $message = $this->message();
        $message->replies()->create(['admin_id' => $this->admin->id, 'body' => 'Bonjour.', 'locale' => 'fr'])
            ->forceFill(['sent_at' => now()])->save();

        $message->markHandled();
        $this->assertTrue($message->fresh()->isHandled());
        $this->assertNotNull($message->fresh()->handled_at);

        $message->reopen();
        $this->assertSame(ContactMessage::REPLIED, $message->fresh()->status);
        $this->assertNull($message->fresh()->handled_at);
    }

    public function test_an_old_handled_message_keeps_its_state(): void
    {
        $migration = require database_path('migrations/2026_12_11_000003_create_contact_replies_table.php');
        $migration->down();
        DB::table('contact_messages')->insert([
            ['email' => 'a@exemple.fr', 'topic' => 'bug', 'message' => 'Ancien, traité.', 'language' => 'fr', 'handled_at' => now(), 'created_at' => now(), 'updated_at' => now()],
            ['email' => 'b@exemple.fr', 'topic' => 'bug', 'message' => 'Ancien, à traiter.', 'language' => 'fr', 'handled_at' => null, 'created_at' => now(), 'updated_at' => now()],
        ]);

        $migration->up();

        $this->assertSame(ContactMessage::HANDLED, ContactMessage::query()->where('email', 'a@exemple.fr')->value('status'));
        $this->assertSame(ContactMessage::NEW, ContactMessage::query()->where('email', 'b@exemple.fr')->value('status'));
    }

    public function test_the_admin_approves_the_sender_as_a_teacher(): void
    {
        Notification::fake();
        $sender = User::factory()->create(['email' => 'maria@liceo.example']);
        $pending = TeacherVerificationRequest::query()->create(['user_id' => $sender->id, 'institution' => 'Liceo']);
        $message = $this->message();
        $this->actingAs($this->admin);

        Livewire::test(ViewContactMessage::class, ['record' => $message->getRouteKey()])->callAction('approveTeacher');

        $this->assertTrue($sender->fresh()->isTeacher());
        $this->assertSame(TeacherVerificationRequest::APPROVED, $pending->fresh()->status);
        Notification::assertSentTo($sender, TeacherVerificationDecided::class);
    }

    public function test_the_admin_approves_a_sender_without_a_request(): void
    {
        $sender = User::factory()->create(['email' => 'maria@liceo.example']);
        $message = $this->message();
        $this->actingAs($this->admin);

        Livewire::test(ViewContactMessage::class, ['record' => $message->getRouteKey()])->callAction('approveTeacher');

        $sender->refresh();
        $this->assertTrue($sender->isTeacher());
        $this->assertSame('admin', $sender->teacher_verification_source);
    }

    public function test_an_ordinary_account_cannot_open_a_message(): void
    {
        $message = $this->message();
        $this->actingAs(User::factory()->create());

        $this->get("/admin/contact-messages/{$message->getRouteKey()}")->assertForbidden();
    }

    public function test_the_admin_opens_a_message_without_running_its_html(): void
    {
        $message = ContactMessage::create(['email' => 'x@exemple.fr', 'topic' => 'bug', 'message' => '<script>alert(1)</script> Bouton cassé.', 'language' => 'fr']);
        $this->actingAs($this->admin);

        $page = $this->get("/admin/contact-messages/{$message->getRouteKey()}")->assertOk();

        $this->assertStringNotContainsString('<script>alert(1)</script>', $page->getContent());
        $this->assertStringContainsString('Bouton cassé.', $page->getContent());
    }
}

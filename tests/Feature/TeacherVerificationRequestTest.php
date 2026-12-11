<?php

namespace Tests\Feature;

use App\Actions\Account\DeleteAccount;
use App\Actions\Account\ExportAccountData;
use App\Enums\UserRole;
use App\Filament\Resources\TeacherVerificationRequests\Pages\ManageTeacherVerificationRequests;
use App\Models\TeacherVerificationRequest;
use App\Models\User;
use App\Notifications\NewTeacherVerificationRequest;
use App\Notifications\TeacherVerificationDecided;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Notification;
use Laravel\Sanctum\Sanctum;
use Livewire\Livewire;
use Tests\TestCase;

class TeacherVerificationRequestTest extends TestCase
{
    use RefreshDatabase;

    /** @return array<string, mixed> */
    private function teacherSignup(array $extra = []): array
    {
        return [
            'name' => 'Martin', 'first_name' => 'Alice', 'email' => 'alice@lycee-inconnu.org',
            'password' => 'motdepasse-solide', 'usage_category' => 'teacher', ...$extra,
        ];
    }

    public function test_an_old_client_still_gets_the_same_refusal(): void
    {
        $this->postJson('/api/auth/register', $this->teacherSignup())
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['email']);

        $this->assertDatabaseCount('teacher_verification_requests', 0);
    }

    public function test_a_new_client_registers_with_a_pending_request(): void
    {
        Notification::fake();
        $admin = User::factory()->admin()->create();

        $this->postJson('/api/auth/register', $this->teacherSignup([
            'request_teacher_verification' => true,
            'teacher_institution' => 'Lycée Exemple, Troyes',
            'teacher_message' => 'Prof de NSI.',
        ]))->assertCreated()->assertJsonPath('data.user.role', 'student');

        $user = User::query()->firstWhere('email', 'alice@lycee-inconnu.org');
        $this->assertDatabaseHas('teacher_verification_requests', [
            'user_id' => $user->id, 'institution' => 'Lycée Exemple, Troyes', 'status' => 'pending',
        ]);
        Notification::assertSentTo($admin, NewTeacherVerificationRequest::class);
    }

    public function test_the_request_flag_needs_an_institution(): void
    {
        $this->postJson('/api/auth/register', $this->teacherSignup(['request_teacher_verification' => true]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['teacher_institution']);
    }

    public function test_an_account_asks_once_and_reads_the_state(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'bob@gmail.com']);
        Sanctum::actingAs($user);

        $this->getJson('/api/me/teacher-verification')->assertOk()->assertJsonPath('data', null);

        $this->postJson('/api/me/teacher-verification', ['institution' => 'Collège Exemple'])
            ->assertCreated()->assertJsonPath('data.status', 'pending');

        $this->postJson('/api/me/teacher-verification', ['institution' => 'Collège Exemple'])
            ->assertStatus(409);

        $this->getJson('/api/me/teacher-verification')->assertJsonPath('data.institution', 'Collège Exemple');
    }

    public function test_an_unconfirmed_email_or_a_teacher_cannot_ask(): void
    {
        Sanctum::actingAs(User::factory()->unverified()->create());
        $this->postJson('/api/me/teacher-verification', ['institution' => 'X'])->assertForbidden();

        Sanctum::actingAs(User::factory()->teacher()->create());
        $this->postJson('/api/me/teacher-verification', ['institution' => 'X'])->assertStatus(409);
    }

    public function test_the_admin_approves_and_the_role_follows(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'bob@lycee-inconnu.org']);
        $request = TeacherVerificationRequest::query()->create(['user_id' => $user->id, 'institution' => 'Lycée X', 'locale' => 'en']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageTeacherVerificationRequests::class)
            ->callTableAction('approve', $request)
            ->assertHasNoTableActionErrors();

        $this->assertSame(UserRole::Teacher, $user->fresh()->role);
        $this->assertNotNull($user->fresh()->teacher_verified_at);
        $this->assertSame('approved', $request->fresh()->status);
        Notification::assertSentTo($user, TeacherVerificationDecided::class, fn ($notification) => $notification->locale === 'en');
    }

    public function test_approving_an_unconfirmed_account_waits_for_the_email(): void
    {
        Notification::fake();
        $user = User::factory()->unverified()->create(['email' => 'eve@lycee-inconnu.org']);
        $request = TeacherVerificationRequest::query()->create(['user_id' => $user->id, 'institution' => 'Lycée X']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageTeacherVerificationRequests::class)->callTableAction('approve', $request);

        $this->assertSame(UserRole::Student, $user->fresh()->role);
        $this->assertNotNull($user->fresh()->teacher_verified_at);
    }

    public function test_approve_with_domain_adds_the_domain(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'carl@lycee-inconnu.org']);
        $request = TeacherVerificationRequest::query()->create(['user_id' => $user->id, 'institution' => 'Lycée X']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageTeacherVerificationRequests::class)
            ->callTableAction('approveWithDomain', $request, ['pattern' => 'lycee-inconnu.org', 'country' => 'France'])
            ->assertHasNoTableActionErrors();

        $this->assertDatabaseHas('academic_domains', ['pattern' => 'lycee-inconnu.org']);
        $this->assertSame(UserRole::Teacher, $user->fresh()->role);
    }

    public function test_the_admin_rejects_with_a_reason(): void
    {
        Notification::fake();
        $user = User::factory()->create(['email' => 'dan@gmail.com']);
        $request = TeacherVerificationRequest::query()->create(['user_id' => $user->id, 'institution' => 'Inconnu']);
        $this->actingAs(User::factory()->admin()->create());

        Livewire::test(ManageTeacherVerificationRequests::class)
            ->callTableAction('reject', $request, ['reason' => 'Établissement introuvable.']);

        $this->assertSame('rejected', $request->fresh()->status);
        $this->assertSame(UserRole::Student, $user->fresh()->role);
        Notification::assertSentTo($user, TeacherVerificationDecided::class);

        Sanctum::actingAs($user);
        $this->getJson('/api/me/teacher-verification')->assertJsonPath('data.decision_note', 'Établissement introuvable.');
    }

    public function test_export_and_deletion_cover_the_requests(): void
    {
        $user = User::factory()->create();
        TeacherVerificationRequest::query()->create(['user_id' => $user->id, 'institution' => 'Lycée X']);

        $export = app(ExportAccountData::class)->handle($user);
        $this->assertSame('Lycée X', $export['teacher_verification_requests'][0]['institution']);

        app(DeleteAccount::class)->handle($user);
        $this->assertDatabaseCount('teacher_verification_requests', 0);
    }
}

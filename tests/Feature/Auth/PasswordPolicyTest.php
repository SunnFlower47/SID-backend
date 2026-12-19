<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use App\Notifications\CustomPasswordResetNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Config;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Tests\TestCase;

class PasswordPolicyTest extends TestCase
{
    use RefreshDatabase;

    private function createSuperAdmin(): array
    {
        foreach (['users.create', 'users.edit', 'users.view'] as $perm) {
            Permission::firstOrCreate(['name' => $perm, 'guard_name' => 'web']);
        }

        $superRole = Role::firstOrCreate(['name' => 'Super Admin', 'guard_name' => 'web']);
        $superRole->syncPermissions(['users.create', 'users.edit', 'users.view']);

        $staffRole = Role::firstOrCreate(['name' => 'Staf Desa', 'guard_name' => 'web']);

        $admin = User::factory()->create([
            'password' => Hash::make(Str::random(16)),
        ]);
        $admin->assignRole($superRole);

        return [$admin, $staffRole];
    }

    private function withStepUp(User $user)
    {
        return $this->actingAs($user)->withSession([
            'auth.step_up_user_id' => $user->id,
            'auth.step_up_totp_at' => now()->timestamp,
            'auth.step_up_strict_at' => now()->timestamp,
        ]);
    }

    public function test_passwords_shorter_than_12_characters_are_rejected_across_all_paths(): void
    {
        [$admin, $staffRole] = $this->createSuperAdmin();
        $shortPass = Str::random(11);
        $targetCurrent = Str::random(16);

        // 1. SettingsController::createUser
        $this->withStepUp($admin)
            ->post(route('settings.users.create'), [
                'name' => 'Operator Baru',
                'email' => 'operator.baru@example.test',
                'password' => $shortPass,
                'password_confirmation' => $shortPass,
                'role' => $staffRole->id,
            ])
            ->assertSessionHasErrors('password');
        $this->assertNull(User::where('email', 'operator.baru@example.test')->first());

        // 2. SettingsController::updateUser
        $target = User::factory()->create(['password' => Hash::make($targetCurrent)]);
        $target->assignRole($staffRole);

        $this->withStepUp($admin)
            ->put(route('settings.users.update', $target), [
                'name' => $target->name,
                'email' => $target->email,
                'password' => $shortPass,
                'password_confirmation' => $shortPass,
                'role' => $staffRole->id,
            ])
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check($targetCurrent, $target->fresh()->password));

        // 3. ProfileController::updatePassword (sesi pengguna berbeda)
        session()->flush();
        $this->actingAs($target)
            ->patch(route('profile.password.update'), [
                'current_password' => $targetCurrent,
                'password' => $shortPass,
                'password_confirmation' => $shortPass,
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        // 4. PasswordController::update
        app()->setLocale('id');
        $this->actingAs($target)
            ->put(route('password.update'), [
                'current_password' => $targetCurrent,
                'password' => $shortPass,
                'password_confirmation' => $shortPass,
            ])
            ->assertSessionHasErrorsIn('updatePassword', 'password');

        // Pastikan pesan error jelas dalam bahasa Indonesia
        $errors = session('errors')->getBag('updatePassword')->get('password');
        $this->assertStringContainsString('12 karakter', implode(' ', $errors));
    }

    public function test_reset_password_rejects_short_password_and_accepts_12_char_passphrase(): void
    {
        Notification::fake();

        $user = User::factory()->create(['password' => Hash::make(Str::random(16))]);
        $this->post('/forgot-password', ['email' => $user->email]);

        $shortPass = Str::random(11);
        $validLowerPass = Str::lower(Str::random(15));

        Notification::assertSentTo($user, CustomPasswordResetNotification::class, function ($notification) use ($user, $shortPass, $validLowerPass) {
            // Tolak 11 karakter
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => $shortPass,
                'password_confirmation' => $shortPass,
            ])->assertSessionHasErrors('password');

            // Terima passphrase 12+ karakter huruf kecil saja (tanpa kompleksitas wajib)
            $this->post('/reset-password', [
                'token' => $notification->token,
                'email' => $user->email,
                'password' => $validLowerPass,
                'password_confirmation' => $validLowerPass,
            ])->assertSessionHasNoErrors()->assertRedirect(route('login'));

            return true;
        });

        $this->assertTrue(Hash::check($validLowerPass, $user->fresh()->password));
    }

    public function test_uncompromised_defaults_false_in_testing_and_true_in_production(): void
    {
        Config::set('auth.password_policy.uncompromised', null);

        $this->app->detectEnvironment(fn () => 'testing');
        $testingRules = Password::defaults()->appliedRules();
        $this->assertSame(12, $testingRules['min']);
        $this->assertFalse($testingRules['uncompromised']);

        $this->app->detectEnvironment(fn () => 'production');
        $prodRules = Password::defaults()->appliedRules();
        $this->assertSame(12, $prodRules['min']);
        $this->assertTrue($prodRules['uncompromised']);
    }

    public function test_compromised_password_is_rejected_when_uncompromised_enabled(): void
    {
        app()->setLocale('id');
        Config::set('auth.password_policy.uncompromised', true);

        $leakedCandidate = Str::random(18);
        $sha1 = strtoupper(sha1($leakedCandidate));
        $suffix = substr($sha1, 5);

        Http::fake([
            'https://api.pwnedpasswords.com/range/*' => Http::response("{$suffix}:150\n00000000000000000000000000000000000:1", 200),
        ]);

        [$admin, $staffRole] = $this->createSuperAdmin();

        $response = $this->withStepUp($admin)->post(route('settings.users.create'), [
            'name' => 'Operator Bocor',
            'email' => 'bocor@example.test',
            'password' => $leakedCandidate,
            'password_confirmation' => $leakedCandidate,
            'role' => $staffRole->id,
        ]);

        $response->assertSessionHasErrors('password');
        $this->assertStringContainsString('kebocoran data', (string) session('errors')->first('password'));
        $this->assertNull(User::where('email', 'bocor@example.test')->first());
    }

    public function test_hibp_unreachable_skips_uncompromised_check_and_logs_warning_without_sensitive_data(): void
    {
        Config::set('auth.password_policy.uncompromised', true);

        $candidate = Str::random(18);
        $sha1 = strtoupper(sha1($candidate));
        $prefix = substr($sha1, 0, 5);
        $targetEmail = 'operator.luring@example.test';

        Http::fake(function () {
            throw new ConnectionException('Connection timed out');
        });

        $warnings = [];
        Log::listen(function ($entry) use (&$warnings) {
            if ($entry->level === 'warning') {
                $warnings[] = $entry->message.' '.json_encode($entry->context);
            }
        });

        [$admin, $staffRole] = $this->createSuperAdmin();

        $this->withStepUp($admin)->post(route('settings.users.create'), [
            'name' => 'Operator Luring',
            'email' => $targetEmail,
            'password' => $candidate,
            'password_confirmation' => $candidate,
            'role' => $staffRole->id,
        ])->assertSessionHasNoErrors();

        $created = User::where('email', $targetEmail)->first();
        $this->assertNotNull($created);
        $this->assertTrue(Hash::check($candidate, $created->password));

        $this->assertNotEmpty($warnings);
        $joined = implode("\n", $warnings);
        $this->assertStringContainsString('HIBP', $joined);
        $this->assertStringNotContainsString($candidate, $joined);
        $this->assertStringNotContainsString($sha1, $joined);
        $this->assertStringNotContainsString($prefix, $joined);
        $this->assertStringNotContainsString($targetEmail, $joined);
    }

    public function test_hibp_http_503_skips_uncompromised_check_cleanly(): void
    {
        Config::set('auth.password_policy.uncompromised', true);

        Http::fake([
            'https://api.pwnedpasswords.com/range/*' => Http::response('Service Unavailable', 503),
        ]);

        $warnings = [];
        Log::listen(function ($entry) use (&$warnings) {
            if ($entry->level === 'warning') {
                $warnings[] = $entry->message.' '.json_encode($entry->context);
            }
        });

        $oldPass = Str::random(14);
        $newPass = Str::random(20);
        $user = User::factory()->create(['password' => Hash::make($oldPass)]);

        $this->actingAs($user)
            ->patch(route('profile.password.update'), [
                'current_password' => $oldPass,
                'password' => $newPass,
                'password_confirmation' => $newPass,
            ])
            ->assertSessionHasNoErrors();

        $this->assertTrue(Hash::check($newPass, $user->fresh()->password));
        $this->assertNotEmpty($warnings);
        $joined = implode("\n", $warnings);
        $this->assertStringContainsString('503', $joined);
        $this->assertStringNotContainsString($newPass, $joined);
    }
}

<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\TestCase;

class TwoFactorSchemaAndEncryptionTest extends TestCase
{
    use RefreshDatabase;

    public function test_users_table_has_two_factor_columns_and_rollback_drops_them(): void
    {
        $expectedColumns = [
            'two_factor_secret',
            'two_factor_recovery_codes',
            'two_factor_confirmed_at',
            'two_factor_last_used_timestep',
            'two_factor_grace_until',
        ];

        foreach ($expectedColumns as $column) {
            $this->assertTrue(Schema::hasColumn('users', $column), "Kolom {$column} harus ada.");
        }

        $migration = require database_path('migrations/2026_12_19_000001_add_two_factor_columns_to_users_table.php');
        $migration->down();

        foreach ($expectedColumns as $column) {
            $this->assertFalse(Schema::hasColumn('users', $column), "Kolom {$column} harus terhapus saat down().");
        }

        $migration->up();

        foreach ($expectedColumns as $column) {
            $this->assertTrue(Schema::hasColumn('users', $column), "Kolom {$column} harus kembali ada saat up().");
        }
    }

    public function test_two_factor_secret_is_encrypted_at_rest_hidden_and_not_mass_assignable(): void
    {
        $dummySecret = 'JBSWY3DPEHPK3PXP';
        $dummyRecovery = json_encode(['hashed-dummy-entry']);

        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);

        // Pastikan tidak fillable
        $user->fill([
            'two_factor_secret' => $dummySecret,
            'two_factor_recovery_codes' => $dummyRecovery,
            'two_factor_last_used_timestep' => 999999,
        ]);
        $user->save();

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNull($user->fresh()->two_factor_recovery_codes);
        $this->assertNull($user->fresh()->two_factor_last_used_timestep);

        // Simpan secara eksplisit
        $user->forceFill([
            'two_factor_secret' => $dummySecret,
            'two_factor_recovery_codes' => $dummyRecovery,
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_timestep' => 123456,
        ])->save();

        $rawRow = DB::table('users')->where('id', $user->id)->first();
        $this->assertNotSame($dummySecret, $rawRow->two_factor_secret);
        $this->assertStringNotContainsString($dummySecret, (string) $rawRow->two_factor_secret);

        $fresh = $user->fresh();
        $this->assertSame($dummySecret, $fresh->two_factor_secret);
        $this->assertTrue($fresh->hasTwoFactorEnabled());

        $array = $fresh->toArray();
        $this->assertArrayNotHasKey('two_factor_secret', $array);
        $this->assertArrayNotHasKey('two_factor_recovery_codes', $array);
        $this->assertArrayNotHasKey('two_factor_last_used_timestep', $array);
    }

    public function test_inertia_shared_auth_user_uses_explicit_allowlist_and_never_exposes_secrets(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $dummySecret = 'NB2W45DFOIZA43L';
        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);
        $user->assignRole('Super Admin');
        $user->forceFill([
            'two_factor_secret' => $dummySecret,
            'two_factor_recovery_codes' => json_encode(['$2y$12$dummyhashvaluehere']),
            'two_factor_confirmed_at' => now(),
            'two_factor_last_used_timestep' => 555666,
            'two_factor_grace_until' => now()->addDays(7),
        ])->save();

        $response = $this->actingAs($user)
            ->withSession([
                'auth.two_factor_verified' => true,
                'auth.two_factor_verified_user_id' => $user->id,
            ])
            ->get(route('dashboard'));

        $response->assertOk();
        $response->assertInertia(fn (Assert $page) => $page
            ->has('auth.user', fn (Assert $authUser) => $authUser
                ->where('id', $user->id)
                ->where('name', $user->name)
                ->where('email', $user->email)
                ->where('roles', ['Super Admin'])
                ->where('two_factor_enabled', true)
                ->where('two_factor_enforced', false)
                ->whereType('two_factor_grace_until', 'string')
            )
            ->missing('auth.user.two_factor_secret')
            ->missing('auth.user.two_factor_recovery_codes')
            ->missing('auth.user.two_factor_last_used_timestep')
        );

        $rawContent = $response->getContent();
        $this->assertStringNotContainsString($dummySecret, $rawContent);
        $this->assertStringNotContainsString('two_factor_secret', $rawContent);
        $this->assertStringNotContainsString('two_factor_recovery_codes', $rawContent);
        $this->assertStringNotContainsString('two_factor_last_used_timestep', $rawContent);
    }

    public function test_app_previous_keys_decrypts_two_factor_secret_after_key_rotation(): void
    {
        $cipher = config('app.cipher', 'AES-256-CBC');
        $oldKey = Encrypter::generateKey($cipher);
        $newKey = Encrypter::generateKey($cipher);
        $dummySecret = 'MZXW6YTBOI63K4P';

        $oldEncrypter = new Encrypter($oldKey, $cipher);
        $ciphertextWithOldKey = $oldEncrypter->encrypt($dummySecret, false);

        $user = User::factory()->create([
            'password' => Str::random(24),
        ]);

        // Simpan ciphertext hasil APP_KEY lama langsung ke kolom DB
        DB::table('users')
            ->where('id', $user->id)
            ->update([
                'two_factor_secret' => $ciphertextWithOldKey,
                'two_factor_confirmed_at' => now(),
            ]);

        // Rotasi ke APP_KEY baru dengan APP_KEY lama di previous_keys
        $rotatedEncrypter = new Encrypter($newKey, $cipher);
        $rotatedEncrypter->previousKeys([$oldKey]);
        $this->app->instance('encrypter', $rotatedEncrypter);
        Crypt::swap($rotatedEncrypter);

        $fresh = $user->fresh();
        $this->assertSame($dummySecret, $fresh->two_factor_secret);

        // Enkripsi baru menggunakan kunci baru dan tetap bisa dibaca
        $newCiphertext = $rotatedEncrypter->encrypt($dummySecret, false);
        $this->assertNotSame($ciphertextWithOldKey, $newCiphertext);
        $this->assertSame($dummySecret, $rotatedEncrypter->decrypt($newCiphertext, false));

        // Pastikan tanpa previousKeys, ciphertext lama gagal didekripsi
        $newOnlyEncrypter = new Encrypter($newKey, $cipher);
        $this->app->instance('encrypter', $newOnlyEncrypter);
        Crypt::swap($newOnlyEncrypter);

        $this->expectException(DecryptException::class);
        $user->fresh()->two_factor_secret;
    }

    public function test_config_exposes_no_two_factor_enabled_kill_switch(): void
    {
        $this->assertArrayNotHasKey('enabled', config('auth.two_factor'));
        $this->assertFalse(config('auth.two_factor.enforced'));
        $this->assertSame(7, config('auth.two_factor.grace_days'));
        $this->assertSame(300, config('auth.two_factor.step_up_timeout'));
    }
}

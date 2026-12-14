<?php

namespace App\Http\Requests\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LoginRequest extends FormRequest
{
    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email', 'max:255'],
            'password' => ['required', 'string', 'max:255'],
        ];
    }

    /**
     * Attempt to authenticate the request's credentials.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        // Remember-me sengaja dimatikan untuk keamanan sesi panel admin
        if (! Auth::attempt($this->only('email', 'password'), false)) {
            $decaySeconds = max(10, (int) config('auth.login_throttle.decay_seconds', 60));

            RateLimiter::hit($this->throttleKey(), $decaySeconds);
            RateLimiter::hit($this->ipThrottleKey(), $decaySeconds);

            $this->recordAuthAudit('login_failed', 'Percobaan login gagal');

            throw ValidationException::withMessages([
                'email' => trans('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->throttleKey());
    }

    /**
     * Ensure the login request is not rate limited on either email+IP or global IP scope.
     *
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $emailIpMax = max(1, (int) config('auth.login_throttle.email_ip_max', 5));
        $ipMax = max(1, (int) config('auth.login_throttle.ip_max', 30));

        $emailIpLimited = RateLimiter::tooManyAttempts($this->throttleKey(), $emailIpMax);
        $ipLimited = RateLimiter::tooManyAttempts($this->ipThrottleKey(), $ipMax);

        if (! $emailIpLimited && ! $ipLimited) {
            return;
        }

        event(new Lockout($this));

        $waitSeconds = [];
        $scopes = [];
        if ($emailIpLimited) {
            $waitSeconds[] = RateLimiter::availableIn($this->throttleKey());
            $scopes[] = 'email_ip';
        }
        if ($ipLimited) {
            $waitSeconds[] = RateLimiter::availableIn($this->ipThrottleKey());
            $scopes[] = 'ip';
        }

        $seconds = max(1, ...$waitSeconds);

        $this->recordAuthAudit('login_locked', 'Akun/IP dikunci sementara akibat terlalu banyak percobaan login', [
            'scopes' => $scopes,
            'retry_after_seconds' => $seconds,
        ]);

        throw ValidationException::withMessages([
            'email' => trans('auth.throttle', [
                'seconds' => $seconds,
                'minutes' => ceil($seconds / 60),
            ]),
        ]);
    }

    /**
     * Get the rate limiting throttle key for email + client IP.
     */
    public function throttleKey(): string
    {
        return Str::transliterate(Str::lower($this->string('email')).'|'.$this->ip());
    }

    /**
     * Get the global per-IP rate limiting throttle key.
     */
    public function ipThrottleKey(): string
    {
        return 'login-ip|'.$this->ip();
    }

    /**
     * Record authentication failure/lockout without leaking raw unknown email or password.
     *
     * @param  array<string, mixed>  $extraProperties
     */
    protected function recordAuthAudit(string $event, string $description, array $extraProperties = []): void
    {
        $normalizedEmail = Str::lower(trim((string) $this->input('email')));
        $user = $normalizedEmail !== ''
            ? User::whereRaw('LOWER(email) = ?', [$normalizedEmail])->first()
            : null;

        $properties = array_merge([
            'event' => $event,
            'ip' => $this->ip(),
            'occurred_at' => now()->toIso8601String(),
        ], $extraProperties);

        if ($user) {
            $properties['user_id'] = $user->id;
        } else {
            $properties['email_hmac'] = $this->hashUnknownEmail($normalizedEmail);
        }

        $logger = activity('auth');
        if ($user) {
            $logger->causedBy($user);
        }
        $logger->withProperties($properties)->log($description);

        Log::warning('Authentication security event', [
            'event' => $event,
            'user_id' => $properties['user_id'] ?? null,
            'email_hmac' => $properties['email_hmac'] ?? null,
            'ip' => $properties['ip'],
            'occurred_at' => $properties['occurred_at'],
        ]);
    }

    protected function hashUnknownEmail(string $normalizedEmail): string
    {
        $secret = (string) config('app.key');
        if (str_starts_with($secret, 'base64:')) {
            $decoded = base64_decode(substr($secret, 7), true);
            $secret = is_string($decoded) ? $decoded : $secret;
        }

        if (strlen($secret) < 32) {
            throw new RuntimeException('APP_KEY tidak tersedia atau panjangnya kurang dari 32 byte untuk hashing audit auth.');
        }

        return hash_hmac('sha256', $normalizedEmail, $secret);
    }
}

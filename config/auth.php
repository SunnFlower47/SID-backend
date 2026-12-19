<?php

use App\Models\User;

return [

    /*
    |--------------------------------------------------------------------------
    | Authentication Defaults
    |--------------------------------------------------------------------------
    |
    | This option defines the default authentication "guard" and password
    | reset "broker" for your application. You may change these values
    | as required, but they're a perfect start for most applications.
    |
    */

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'web'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Authentication Guards
    |--------------------------------------------------------------------------
    |
    | Next, you may define every authentication guard for your application.
    | Of course, a great default configuration has been defined for you
    | which utilizes session storage plus the Eloquent user provider.
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | Supported: "session"
    |
    */

    'guards' => [
        'web' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | User Providers
    |--------------------------------------------------------------------------
    |
    | All authentication guards have a user provider, which defines how the
    | users are actually retrieved out of your database or other storage
    | system used by the application. Typically, Eloquent is utilized.
    |
    | If you have multiple user tables or models you may configure multiple
    | providers to represent the model / table. These providers may then
    | be assigned to any extra authentication guards you have defined.
    |
    | Supported: "database", "eloquent"
    |
    */

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => env('AUTH_MODEL', User::class),
        ],

        // 'users' => [
        //     'driver' => 'database',
        //     'table' => 'users',
        // ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Resetting Passwords
    |--------------------------------------------------------------------------
    |
    | These configuration options specify the behavior of Laravel's password
    | reset functionality, including the table utilized for token storage
    | and the user provider that is invoked to actually retrieve users.
    |
    | The expiry time is the number of minutes that each reset token will be
    | considered valid. This security feature keeps tokens short-lived so
    | they have less time to be guessed. You may change this as needed.
    |
    | The throttle setting is the number of seconds a user must wait before
    | generating more password reset tokens. This prevents the user from
    | quickly generating a very large amount of password reset tokens.
    |
    */

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => env('AUTH_PASSWORD_RESET_TOKEN_TABLE', 'password_reset_tokens'),
            'expire' => (int) env('AUTH_PASSWORD_RESET_EXPIRE', 15),
            'throttle' => (int) env('AUTH_PASSWORD_RESET_THROTTLE', 60),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | Password Confirmation Timeout
    |--------------------------------------------------------------------------
    |
    | Here you may define the number of seconds before a password confirmation
    | window expires and users are asked to re-enter their password via the
    | confirmation screen. By default, the timeout lasts for three hours.
    |
    */

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 1800), // 30 menit (sebelumnya 3 jam)

    /*
    |--------------------------------------------------------------------------
    | Password Policy Settings
    |--------------------------------------------------------------------------
    |
    | Kebijakan kekuatan kata sandi terpusat untuk seluruh jalur autentikasi
    | dan manajemen pengguna.
    |
    */

    'password_policy' => [
        'min_length' => max(8, (int) env('AUTH_PASSWORD_MIN_LENGTH', 12)),
        'uncompromised' => env('AUTH_PASSWORD_UNCOMPROMISED') !== null
            ? filter_var(env('AUTH_PASSWORD_UNCOMPROMISED'), FILTER_VALIDATE_BOOLEAN)
            : null,
        'uncompromised_timeout' => max(1, (int) env('AUTH_PASSWORD_UNCOMPROMISED_TIMEOUT', 3)),
    ],

    'login_throttle' => [
        'email_ip_max' => max(1, (int) env('AUTH_LOGIN_MAX_ATTEMPTS', 5)),
        'ip_max' => max(1, (int) env('AUTH_LOGIN_IP_MAX_ATTEMPTS', 30)),
        'decay_seconds' => max(10, (int) env('AUTH_LOGIN_DECAY_SECONDS', 60)),
    ],

    'dev_default_user_password' => env('DEV_DEFAULT_USER_PASSWORD'),

    /*
    |--------------------------------------------------------------------------
    | Two-Factor Authentication (TOTP RFC 6238) Settings
    |--------------------------------------------------------------------------
    |
    | Tidak ada kill-switch TWO_FACTOR_ENABLED. Penegakan wajib rollout
    | dikendalikan lewat TWO_FACTOR_ENFORCED dan masa tenggang
    | TWO_FACTOR_GRACE_DAYS.
    |
    */

    'two_factor' => [
        'enforced' => filter_var(env('TWO_FACTOR_ENFORCED', false), FILTER_VALIDATE_BOOLEAN),
        'grace_days' => max(0, (int) env('TWO_FACTOR_GRACE_DAYS', 7)),
        'window' => max(0, (int) env('AUTH_2FA_WINDOW', 1)),
        'recovery_code_count' => max(4, (int) env('AUTH_2FA_RECOVERY_CODE_COUNT', 8)),
        'max_attempts' => max(1, (int) env('AUTH_2FA_MAX_ATTEMPTS', 5)),
        'ip_max_attempts' => max(1, (int) env('AUTH_2FA_IP_MAX_ATTEMPTS', 30)),
        'decay_seconds' => max(10, (int) env('AUTH_2FA_DECAY_SECONDS', 60)),
        'step_up_timeout' => max(60, (int) env('AUTH_STEP_UP_TIMEOUT', 300)),
        'issuer' => env('AUTH_2FA_ISSUER', env('APP_NAME', 'Sistem Informasi Desa Cibatu')),
    ],

];

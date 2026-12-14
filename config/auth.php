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
            'expire' => 60,
            'throttle' => 60,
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

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

    /*
    |--------------------------------------------------------------------------
    | One-Time Codes (WhatsApp)
    |--------------------------------------------------------------------------
    |
    | Beneficiaries sign in with a code sent to their phone on WhatsApp, and
    | staff confirm their password with a second code. After `max_attempts`
    | wrong codes or passwords the account is locked for `lockout_seconds`.
    |
    */

    /*
    | Countries whose mobile numbers may sign in (calling codes, the first is
    | the default in the forms). The service runs in Saudi Arabia (966);
    | add 970,972 to let the team test with Palestinian numbers.
    */
    'phone_countries' => explode(',', (string) env('AUTH_PHONE_COUNTRIES', '966')),

    /*
    | Codes (DEC-AUTH-002, DEC-AUTH-003, PND-AUTH-01): five wrong tries kill a code;
    | ten codes per number (or staff account) and purpose in 24 rolling hours, one a
    | minute at most; three killed codes within 24 hours lock 15 minutes, then one hour,
    | then 24 hours. A sign-in, or 24 hours without a failure, starts over.
    | `lockout_seconds` is the staff password lock (five wrong passwords).
    */
    'one_time_codes' => [
        'length' => 6,
        'expires_minutes' => 5,
        'resend_after_seconds' => 60,
        'max_attempts' => 5,
        'lockout_seconds' => 900,
        'daily_limit' => 10,
        'window_hours' => 24,
        'strikes_to_lock' => 3,
        'lock_minutes' => [15, 60, 1440],
        // LIM-AUTH-01: a beneficiary code is issued and sent after the response; a send
        // that has not started within this many seconds of its reservation is dropped.
        'deferred_send_max_seconds' => 30,
    ],

    /*
    | A staff device trusted after a full sign-in: 30 days from the grant, never
    | renewed, and it spares the two-factor code only (DEC-AUTH-004, PND-AUTH-06).
    */
    'trusted_devices' => [
        'days' => 30,
        'cookie' => 'anis_trusted_device',
    ],

    /*
    | The minimal security log (DEC-AUTH-008): 90 days for now, to be reviewed against
    | the association's approved retention policy.
    */
    'security_events' => [
        'retention_days' => 90,
    ],

    /*
    | An approved number change waits this long for the beneficiary to confirm the new
    | number with a code (DEC-AUTH-006).
    */
    'phone_changes' => [
        'approval_hours' => 72,
    ],

];

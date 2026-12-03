<?php

namespace App\Enums;

enum OtpPurpose: string
{
    case EmailVerification = 'email_verification';
    case PasswordReset = 'password_reset';
    case EmailChange = 'email_change';

    /**
     * Short phrase used in the email, for example "to verify your email".
     */
    public function reason(): string
    {
        return match ($this) {
            self::EmailVerification => 'verify your email address',
            self::PasswordReset => 'reset your password',
            self::EmailChange => 'confirm your new email address',
        };
    }

    /**
     * The headline of the code email.
     */
    public function heading(): string
    {
        return match ($this) {
            self::EmailVerification => 'Verify your email',
            self::PasswordReset => 'Reset your password',
            self::EmailChange => 'Confirm your new email',
        };
    }

    /**
     * The sentence above the code.
     */
    public function intro(string $site): string
    {
        return match ($this) {
            self::EmailVerification => "Thanks for joining {$site}. Enter this code to verify your email address and finish creating your account.",
            self::PasswordReset => 'We received a request to reset the password of your account. Enter this code on the reset page to continue.',
            self::EmailChange => "You asked to use this address for your {$site} account. Enter this code to confirm it.",
        };
    }
}

<?php

namespace App\Support;

use App\Services\AppSettings;

/**
 * Site identity for email templates, read from the same admin settings the website uses, so a new logo or
 * name in the admin panel shows up in every email without touching a template.
 */
final class MailBrand
{
    /**
     * @return array{name: string, tagline: string, logo: string|null, home: string, contact: string, support_email: string|null, footer_text: string, year: int}
     */
    public static function data(): array
    {
        $settings = app(AppSettings::class);
        $logo = $settings->logoUrl();

        return [
            'name' => (string) $settings->get('general.site_name'),
            'tagline' => (string) $settings->get('general.tagline'),
            // Mail clients load images from the open internet, so the logo must be an absolute URL.
            'logo' => $logo === null ? null : (preg_match('#^https?://#i', $logo) === 1 ? $logo : url($logo)),
            'home' => url('/'),
            'contact' => route('contact'),
            'support_email' => filled($settings->get('contact.support_email')) ? (string) $settings->get('contact.support_email') : null,
            'footer_text' => (string) $settings->get('general.footer_text'),
            'year' => now()->year,
        ];
    }

    /**
     * Whole dollars and cents for a cent amount, e.g. 1250 becomes "$12.50".
     */
    public static function money(int $cents): string
    {
        return '$'.number_format($cents / 100, 2);
    }

    /**
     * "ada@example.com" becomes "a**@example.com": enough to recognise, not enough to harvest.
     */
    public static function maskEmail(string $email): string
    {
        [$local, $domain] = array_pad(explode('@', $email, 2), 2, '');

        return mb_substr($local, 0, 1).str_repeat('*', max(2, mb_strlen($local) - 1)).($domain === '' ? '' : '@'.$domain);
    }
}

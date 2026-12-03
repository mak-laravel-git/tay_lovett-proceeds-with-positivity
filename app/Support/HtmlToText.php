<?php

namespace App\Support;

/**
 * A readable plain-text copy of an HTML email. Link targets are kept, because a text-only reader has no
 * other way to reach a verify or reset URL.
 */
final class HtmlToText
{
    public static function convert(string $html): string
    {
        // Parts marked <!--text-skip-->...<!--/text-skip--> (the hidden inbox preview line) are for HTML readers only.
        $text = preg_replace('#<!--\s*text-skip\s*-->.*?<!--\s*/text-skip\s*-->#is', '', $html) ?? $html;
        $text = preg_replace('#<(style|script|head)\b[^>]*>.*?</\1>#is', '', $text) ?? $text;

        // <a href="https://x">label</a> becomes "label (https://x)" so the URL survives.
        $text = preg_replace_callback(
            '#<a\b[^>]*\bhref\s*=\s*(["\'])(.*?)\1[^>]*>(.*?)</a>#is',
            static function (array $match): string {
                $label = trim(strip_tags($match[3]));
                $url = html_entity_decode($match[2]);

                if ($label === '' || $label === $url || str_starts_with($url, 'mailto:') && $label === substr($url, 7)) {
                    return $url;
                }

                return str_starts_with($url, 'http') ? "{$label} ({$url})" : $label;
            },
            $text,
        ) ?? $text;

        $text = preg_replace('#<br\s*/?>|</(p|div|tr|h[1-6]|li|table)>#i', "\n", $text) ?? $text;
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[ \t\x{00A0}]+/u', ' ', $text) ?? $text;
        $text = preg_replace('/ *\n */', "\n", $text) ?? $text;

        return trim(preg_replace("/\n{3,}/", "\n\n", $text) ?? $text);
    }
}

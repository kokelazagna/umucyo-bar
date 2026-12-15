<?php

namespace App\Support\Landing;

use Illuminate\Support\Str;

/**
 * The privacy notice and the terms of service, each in one Markdown file (resources/legal). Text in [square brackets]
 * is still open: it is marked on a development computer and keeps the page offline everywhere else. {phone} and
 * {email} come from config/landing.php; a missing one counts as open.
 */
final class LegalText
{
    /** address => title */
    public const TITLES = ['privacy' => 'Privacy notice', 'terms' => 'Terms of service'];

    /** [text] that is not a link. */
    private const OPEN = '/\[([^\[\]]+)\](?!\()/';

    public static function available(string $name): bool
    {
        return config('landing.enabled') && (config('landing.legal_drafts') || self::openPoints($name) === 0);
    }

    public static function openPoints(string $name): int
    {
        return preg_match_all(self::OPEN, self::source($name));
    }

    /** The same wording always has the same version; resources/legal in the Git history holds the text behind it. */
    public static function version(string $name): string
    {
        return hash('sha256', str_replace("\r\n", "\n", file_get_contents(resource_path('legal/'.$name.'.md'))));
    }

    /** @return array{name: string, title: string, open: int, html: string, sections: array<string, string>} */
    public static function read(string $name): array
    {
        $html = Str::markdown(self::source($name), ['html_input' => 'escape', 'allow_unsafe_links' => false]);
        $sections = [];
        $html = preg_replace_callback('~<h2>(.*?)</h2>~', function (array $m) use (&$sections) {
            $id = Str::slug(strip_tags(html_entity_decode($m[1])));
            $sections[$id] = html_entity_decode(strip_tags($m[1]));

            return '<h2 id="'.$id.'">'.$m[1].'</h2>';
        }, $html);
        $table = 0;
        $html = preg_replace_callback('~<table>(.*?)</table>~s', function (array $m) use (&$table) {
            return '<div class="lp-table-wrap" tabindex="0" role="region" aria-label="Table '.(++$table).'"><table>'.$m[1].'</table></div>';
        }, $html);

        return ['name' => $name, 'title' => self::TITLES[$name], 'open' => self::openPoints($name),
            'html' => preg_replace(self::OPEN, '<mark>[$1]</mark>', $html), 'sections' => $sections];
    }

    private static function source(string $name): string
    {
        $digits = preg_replace('/\D/', '', (string) config('landing.whatsapp'));
        $phone = preg_match('/^250(\d{3})(\d{3})(\d{3})$/', $digits, $p) ? "+250 {$p[1]} {$p[2]} {$p[3]}" : ($digits !== '' ? '+'.$digits : '[phone]');

        return strtr(file_get_contents(resource_path('legal/'.$name.'.md')),
            ['{phone}' => $phone, '{email}' => (string) config('landing.email') ?: '[e-mail]']);
    }
}

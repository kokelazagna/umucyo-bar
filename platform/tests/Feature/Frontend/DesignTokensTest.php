<?php

namespace Tests\Feature\Frontend;

use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * F0 acceptance criteria 1 and 3: the stylesheets use tokens only, and the
 * token pairs meet WCAG 2.2 AA contrast in both themes. Reads the CSS files
 * themselves, so a token change that breaks contrast fails here.
 */
class DesignTokensTest extends TestCase
{
    private const CSS = __DIR__.'/../../../resources/css/';

    /** Text pairs: 4.5:1 (WCAG 1.4.3). [foreground, background]. */
    private const TEXT_PAIRS = [
        ['--ub-text', '--ub-bg'], ['--ub-text', '--ub-surface'], ['--ub-text', '--ub-surface-raised'], ['--ub-text', '--ub-surface-sunken'],
        ['--ub-text-muted', '--ub-bg'], ['--ub-text-muted', '--ub-surface'], ['--ub-text-muted', '--ub-surface-raised'], ['--ub-text-muted', '--ub-surface-sunken'],
        ['--ub-primary', '--ub-surface'], ['--ub-primary', '--ub-bg'], ['--ub-primary', '--ub-primary-soft'],
        ['--ub-on-primary', '--ub-primary'], ['--ub-on-danger', '--ub-danger'],
        ['--ub-success-text', '--ub-success-soft'], ['--ub-warning-text', '--ub-warning-soft'],
        ['--ub-danger-text', '--ub-danger-soft'], ['--ub-info-text', '--ub-info-soft'],
        ['--ub-success-text', '--ub-surface'], ['--ub-warning-text', '--ub-surface'], ['--ub-danger-text', '--ub-surface'],
        ['--ub-surface', '--ub-text'], // tooltip bubble
    ];

    /** Non-text pairs: 3:1 (WCAG 1.4.11): input borders, focus and selection indicators. */
    private const UI_PAIRS = [
        ['--ub-border-input', '--ub-surface'], ['--ub-border-input', '--ub-bg'],
        ['--ub-primary', '--ub-surface'], ['--ub-primary', '--ub-surface-raised'],
    ];

    public static function themes(): array
    {
        return ['light' => ['light'], 'dark' => ['dark']];
    }

    #[DataProvider('themes')]
    public function test_text_and_ui_pairs_meet_wcag_aa(string $theme): void
    {
        $tokens = self::tokens($theme);
        $failures = [];
        foreach ([[self::TEXT_PAIRS, 4.5], [self::UI_PAIRS, 3.0]] as [$pairs, $minimum]) {
            foreach ($pairs as [$fg, $bg]) {
                $ratio = self::ratio(self::resolve($tokens, $fg), self::resolve($tokens, $bg));
                if ($ratio < $minimum) {
                    $failures[] = sprintf('%s on %s = %.2f:1 (needs %.1f)', $fg, $bg, $ratio, $minimum);
                }
            }
        }

        $this->assertSame([], $failures, "{$theme} theme contrast failures");
    }

    public function test_component_styles_use_tokens_only(): void
    {
        foreach (['base.css', 'components.css'] as $file) {
            $css = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(self::CSS.$file));

            $this->assertDoesNotMatchRegularExpression('/#[0-9a-fA-F]{3,8}\b/', $css, "{$file}: raw hex colour");
            $this->assertDoesNotMatchRegularExpression('/\b(rgb|rgba|hsl|hsla)\(/', $css, "{$file}: raw colour function");
            $this->assertDoesNotMatchRegularExpression('/z-index:\s*-?\d/', $css, "{$file}: raw z-index");
            $this->assertDoesNotMatchRegularExpression('/font-family:\s*+(?!inherit|var\()/', $css, "{$file}: raw font family");
        }
    }

    public function test_every_referenced_token_is_defined(): void
    {
        $defined = array_keys(self::tokens('light'));
        foreach (['base.css', 'components.css'] as $file) {
            $css = (string) file_get_contents(self::CSS.$file);
            preg_match_all('/var\((--ub-[a-z0-9-]+)/', $css, $m);
            // Component-local properties (e.g. --ub-btn-h, set per size modifier) are declared in the file itself.
            preg_match_all('/(--ub-[a-z0-9-]+)\s*:/', $css, $local);
            $missing = array_diff(array_unique($m[1]), $defined, $local[1], ['--ub-offline-bar-h']); // set at runtime, has a fallback
            $this->assertSame([], array_values($missing), "{$file} uses undefined tokens");
        }
    }

    public function test_dark_theme_only_overrides_existing_tokens(): void
    {
        $light = self::block('light');
        $dark = self::block('dark');

        $this->assertSame([], array_values(array_diff(array_keys($dark), array_keys($light))));
        $this->assertGreaterThan(30, count($dark), 'the dark theme is a full set, not a partial one');
    }

    /** @return array<string, string> light tokens, overridden by dark ones when $theme is dark */
    private static function tokens(string $theme): array
    {
        return $theme === 'dark' ? array_merge(self::block('light'), self::block('dark')) : self::block('light');
    }

    /** @return array<string, string> */
    private static function block(string $theme): array
    {
        $css = preg_replace('#/\*.*?\*/#s', '', (string) file_get_contents(self::CSS.'tokens.css'));
        $selector = $theme === 'dark' ? ':root[data-theme="dark"]' : ':root';
        $pattern = '/(?:^|\n)'.preg_quote($selector, '/').'\s*\{(.*?)\n\}/s';
        if (! preg_match($pattern, (string) $css, $match)) {
            throw new \RuntimeException("No {$selector} block in tokens.css");
        }
        preg_match_all('/(--ub-[a-z0-9-]+)\s*:\s*([^;]+);/', $match[1], $pairs, PREG_SET_ORDER);

        return array_column(array_map(fn ($p) => [$p[1], trim($p[2])], $pairs), 1, 0);
    }

    private static function resolve(array $tokens, string $name, int $depth = 0): string
    {
        $value = $tokens[$name] ?? throw new \RuntimeException("Undefined token {$name}");
        if (preg_match('/^var\((--ub-[a-z0-9-]+)\)$/', $value, $ref) && $depth < 10) {
            return self::resolve($tokens, $ref[1], $depth + 1);
        }
        if (! preg_match('/^#([0-9a-f]{6})$/i', $value)) {
            throw new \RuntimeException("{$name} is not a plain #rrggbb colour: {$value}");
        }

        return $value;
    }

    private static function ratio(string $a, string $b): float
    {
        [$la, $lb] = [self::luminance($a), self::luminance($b)];

        return (max($la, $lb) + 0.05) / (min($la, $lb) + 0.05);
    }

    private static function luminance(string $hex): float
    {
        $channels = array_map(function (string $pair): float {
            $c = hexdec($pair) / 255;

            return $c <= 0.04045 ? $c / 12.92 : (($c + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $channels[0] + 0.7152 * $channels[1] + 0.0722 * $channels[2];
    }
}

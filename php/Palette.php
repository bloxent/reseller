<?php

declare(strict_types=1);

namespace Reseller;

/** Two colours of a seller become all colours of a page, in the light and in the dark. src/palette.ts counts the same for the preview. */
final class Palette
{
    public const string COLOUR = '#3f7fbf';

    public const string GROUND = '#2b3440';

    /** @return array{light: array<string, string>, dark: array<string, string>} */
    public static function of(string $colour, string $ground): array
    {
        [$hue, $much] = self::hsl($ground);
        $few = min($much, 0.4);
        $dark = ['background' => self::hex($hue, $few, 0.11), 'surface' => self::hex($hue, $few, 0.15), 'raised' => self::hex($hue, $few, 0.2), 'menu' => self::hex($hue, $few, 0.085), 'line' => self::hex($hue, $few * 0.8, 0.29), 'text' => self::hex($hue, $few * 0.5, 0.93), 'quiet' => self::hex($hue, $few * 0.5, 0.72), 'console' => self::hex($hue, $few, 0.065)];
        $light = ['background' => self::hex($hue, $few, 0.93), 'surface' => self::hex($hue, $few, 0.985), 'raised' => self::hex($hue, $few, 0.955), 'menu' => self::hex($hue, $few, 0.895), 'line' => self::hex($hue, $few * 0.8, 0.77), 'text' => self::hex($hue, $few, 0.13), 'quiet' => self::hex($hue, $few * 0.6, 0.35), 'console' => self::hex($hue, $few, 0.13)];
        foreach (['light' => &$light, 'dark' => &$dark] as &$one) {
            $one['main'] = $colour;
            $one['on'] = self::on($colour);
            $one['mark'] = self::readable($colour, $one['surface'], 4.5);
            $one['said'] = '#e8e8ea';
        }
        unset($one);

        return ['light' => $light, 'dark' => $dark];
    }

    /** What is written on a colour. Between the two there are a few on which only real black can be read. */
    private static function on(string $colour): string
    {
        $on = self::contrast('#161616', $colour) >= self::contrast('#ffffff', $colour) ? '#161616' : '#ffffff';

        return self::contrast($on, $colour) >= 4.5 ? $on : '#000000';
    }

    /** Written so that they win over the ones of the theme: of the panel's own look, and of Roost. */
    public static function css(string $colour, string $ground): string
    {
        $all = self::of($colour, $ground);
        $css = '';
        foreach ($all as $scheme => $c) {
            $tokens = ['background' => $c['background'], 'foreground' => $c['text'], 'card' => $c['surface'], 'card-foreground' => $c['text'], 'popover' => $c['raised'], 'popover-foreground' => $c['text'], 'primary' => $c['main'], 'primary-foreground' => $c['on'],
                'secondary' => $c['raised'], 'secondary-foreground' => $c['text'], 'muted' => $c['raised'], 'muted-foreground' => $c['quiet'], 'accent' => $c['mark'], 'accent-foreground' => $c['surface'], 'border' => $c['line'], 'input' => $c['raised'], 'input-border' => $c['line'], 'ring' => $c['mark'],
                'sunken' => $c['background'], 'terminal-background' => $c['console'], 'terminal-foreground' => $c['said'], 'chart-1' => $c['mark'], 'theme-color' => $c['menu'],
                'sidebar' => $c['menu'], 'sidebar-foreground' => $c['text'], 'sidebar-primary' => $c['main'], 'sidebar-primary-foreground' => $c['on'], 'sidebar-accent' => $c['raised'], 'sidebar-accent-foreground' => $c['text'], 'sidebar-border' => $c['line'], 'sidebar-ring' => $c['mark']];
            $css .= ":root:root:root.$scheme{".self::rows($tokens).'}';
        }
        $roost = [];
        foreach ($all as $scheme => $c) {
            $roost += array_combine(array_map(fn (string $one): string => "roost-$scheme-$one", ['background', 'surface', 'raised', 'menu', 'line', 'text', 'quiet', 'primary', 'mark', 'frame', 'chart', 'console', 'consoletext']),
                [$c['background'], $c['surface'], $c['raised'], $c['menu'], $c['line'], $c['text'], $c['quiet'], $c['main'], $c['mark'], $c['menu'], $c['mark'], $c['console'], $c['said']]);
        }

        return $css.':root:root:root{'.self::rows($roost).'}';
    }

    /** @param array<string, string> $tokens */
    private static function rows(array $tokens): string
    {
        return implode('', array_map(fn (string $name, string $value): string => "--$name:$value;", array_keys($tokens), $tokens));
    }

    /** Moves a colour towards black or white until it can be read on its ground. */
    public static function readable(string $colour, string $on, float $need): string
    {
        $to = self::light($on) > 0.18 ? 0 : 255;
        for ($step = 0; $step < 20 && self::contrast($colour, $on) < $need; $step++) {
            $colour = '#'.implode('', array_map(fn (string $one): string => self::two(hexdec($one) + ($to - hexdec($one)) * 0.12), str_split(substr($colour, 1), 2)));
        }

        return self::contrast($colour, $on) < $need ? ($to === 0 ? '#000000' : '#ffffff') : $colour;
    }

    public static function contrast(string $a, string $b): float
    {
        [$x, $y] = [self::light($a), self::light($b)];

        return (max($x, $y) + 0.05) / (min($x, $y) + 0.05);
    }

    private static function light(string $hex): float
    {
        [$r, $g, $b] = array_map(function (string $one): float {
            $value = hexdec($one) / 255;

            return $value <= 0.04045 ? $value / 12.92 : (($value + 0.055) / 1.055) ** 2.4;
        }, str_split(substr($hex, 1), 2));

        return 0.2126 * $r + 0.7152 * $g + 0.0722 * $b;
    }

    /** @return array{float, float} hue in degrees, and how much of it */
    private static function hsl(string $hex): array
    {
        [$r, $g, $b] = array_map(fn (string $one): float => hexdec($one) / 255, str_split(substr($hex, 1), 2));
        [$most, $least] = [max($r, $g, $b), min($r, $g, $b)];
        $far = $most - $least;
        if ($far < 0.00001) {
            return [0.0, 0.0];
        }
        $hue = match (true) {
            $most === $r => fmod(($g - $b) / $far + 6, 6), $most === $g => ($b - $r) / $far + 2, default => ($r - $g) / $far + 4,
        };

        return [$hue * 60, $far / (1 - abs($most + $least - 1))];
    }

    private static function hex(float $hue, float $much, float $light): string
    {
        $far = $much * min($light, 1 - $light);
        $part = function (int $n) use ($hue, $light, $far): float {
            $k = fmod($n + $hue / 30, 12);

            return $light - $far * max(-1, min($k - 3, 9 - $k, 1));
        };

        return '#'.self::two($part(0) * 255).self::two($part(8) * 255).self::two($part(4) * 255);
    }

    private static function two(float $value): string
    {
        return str_pad(dechex((int) floor(max(0, min(255, $value)) + 0.5)), 2, '0', STR_PAD_LEFT);
    }
}

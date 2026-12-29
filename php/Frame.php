<?php

declare(strict_types=1);

namespace Reseller;

use Symfony\Component\Mime\Email;

/** One letter in the look of a seller: HTML that old mail programs understand too, and the same words as plain text. Every word is escaped here. */
final class Frame
{
    /** @param array{subject: string, language: string, hello?: string, lines: list<string>, facts?: array<string, string>, button?: string, url?: string, after?: list<string>} $doc */
    public static function into(Email $message, Seller $seller, array $doc): void
    {
        $look = Look::of($seller);
        $picture = $look['logo'] === null ? null : \Illuminate\Support\Facades\DB::table('reseller_pictures')->where('id', $look['logo'])->first(['data', 'width', 'height']);
        $source = null;
        if ($picture !== null) {
            // It travels inside the letter: no mail program has to ask the panel for it.
            $message->embed((string) base64_decode((string) $picture->data), 'logo@letter', 'image/png');
            $source = 'cid:logo@letter';
        }
        $message->subject($doc['subject'])->html(self::html($seller, $doc, $source, self::wide($picture)))->text(self::plain($seller, $doc));
    }

    /** @param array<string, mixed> $doc */
    public static function html(Seller $seller, array $doc, ?string $logo = null, int $wide = 0, ?string $scheme = null): string
    {
        $look = Look::of($seller);
        $all = Palette::of($look['colour'], $look['ground']);
        [$c, $d] = [$all['light'], $all['dark']];
        $rtl = $doc['language'] === 'ar';
        $side = $rtl ? 'right' : 'left';
        $name = self::e($seller->title());
        $dark = "body,.page{background:{$d['background']}!important}.sheet{background:{$d['surface']}!important;border-color:{$d['line']}!important}.text{color:{$d['text']}!important}.quiet{color:{$d['quiet']}!important}.mark{color:{$d['mark']}!important}";
        $line = fn (string $words, string $class = 'text', int $size = 16): string => '<p class="'.$class.'" style="margin:0 0 14px;font-size:'.$size.'px;line-height:1.6;color:'.$c[$class === 'text' ? 'text' : 'quiet'].'">'.nl2br(self::e($words), false).'</p>';
        $body = '';
        isset($doc['hello']) && $body .= '<h1 class="text" style="margin:0 0 14px;font-size:21px;line-height:1.35;color:'.$c['text'].'">'.self::e($doc['hello']).'</h1>';
        foreach ($doc['lines'] as $one) {
            $body .= $line($one);
        }
        if (($doc['facts'] ?? []) !== []) {
            $body .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:0 0 16px">';
            foreach ($doc['facts'] as $what => $value) {
                $body .= '<tr><td class="quiet" valign="top" style="padding:3px 0;padding-'.($rtl ? 'left' : 'right').':18px;font-size:14px;line-height:1.6;color:'.$c['quiet'].'">'.self::e((string) $what).'</td><td class="text" style="padding:3px 0;font-size:15px;line-height:1.6;color:'.$c['text'].';word-break:break-word"><bdi>'.self::e($value).'</bdi></td></tr>';
            }
            $body .= '</table>';
        }
        if (isset($doc['button'], $doc['url'])) {
            $url = self::e($doc['url']);
            $body .= '<table role="presentation" cellpadding="0" cellspacing="0" border="0" style="margin:6px 0 18px"><tr><td bgcolor="'.$c['main'].'" style="border-radius:8px;background:'.$c['main'].'"><a href="'.$url.'" target="_blank" style="display:inline-block;padding:13px 24px;font-size:16px;line-height:1.25;font-weight:600;color:'.$c['on'].';text-decoration:none;border-radius:8px">'.self::e($doc['button']).'</a></td></tr></table>'
                .'<p class="quiet" style="margin:0 0 14px;font-size:13px;line-height:1.5;color:'.$c['quiet'].'">'.self::e(Words::say('link', [], $doc['language'], 'mail')).'<br><span dir="ltr" style="word-break:break-all">'.$url.'</span></p>';
        }
        foreach ($doc['after'] ?? [] as $one) {
            $body .= $line($one, 'quiet', 14);
        }
        $head = ($logo === null ? '' : '<img src="'.self::e($logo).'" width="'.$wide.'" alt="'.$name.'" style="display:inline-block;width:'.$wide.'px;height:auto;border:0;vertical-align:middle">&nbsp;&nbsp; ').'<span class="text" style="font-size:17px;font-weight:700;color:'.$c['text'].';vertical-align:middle">'.$name.'</span>';
        $support = (string) $look['support'];
        $foot = '<span class="quiet" style="color:'.$c['quiet'].'">'.$name.($support === '' ? '' : ', <a class="mark" href="'.self::e(str_contains($support, '://') ? $support : "mailto:$support").'" style="color:'.$c['mark'].'">'.self::e($support).'</a>').'</span>';

        return '<!DOCTYPE html><html lang="'.$doc['language'].'" dir="'.($rtl ? 'rtl' : 'ltr').'"><head><meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1"><meta name="color-scheme" content="light dark"><title>'.self::e($doc['subject']).'</title>'
            .'<style>@media(max-width:600px){.in{padding-left:20px!important;padding-right:20px!important}}'.($scheme === 'dark' ? $dark : ($scheme === 'light' ? '' : '@media(prefers-color-scheme:dark){'.$dark.'}')).'</style></head>'
            .'<body class="page" style="margin:0;padding:0;background:'.$c['background'].'"><table role="presentation" class="page" width="100%" cellpadding="0" cellspacing="0" border="0" style="background:'.$c['background'].';font-family:-apple-system,\'Segoe UI\',Roboto,Arial,\'Noto Sans Arabic\',sans-serif"><tr><td align="center" style="padding:28px 12px">'
            .'<table role="presentation" class="sheet" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px;background:'.$c['surface'].';border:1px solid '.$c['line'].';border-radius:12px"><tr><td class="in" align="'.$side.'" style="padding:26px 32px 12px;text-align:'.$side.'">'.$head.'</td></tr>'
            .'<tr><td class="in" align="'.$side.'" style="padding:12px 32px 20px;text-align:'.$side.'">'.$body.'</td></tr></table><table role="presentation" width="100%" cellpadding="0" cellspacing="0" border="0" style="max-width:600px"><tr><td class="in" align="'.$side.'" style="padding:16px 32px;font-size:13px;line-height:1.6;text-align:'.$side.'">'.$foot.'</td></tr></table></td></tr></table></body></html>';
    }

    /** @param array<string, mixed> $doc */
    private static function plain(Seller $seller, array $doc): string
    {
        $facts = implode("\n", array_map(fn (string|int $what, string $value): string => "$what: $value", array_keys($doc['facts'] ?? []), $doc['facts'] ?? []));
        $support = (string) Look::of($seller)['support'];

        return implode("\n\n", array_filter([$doc['hello'] ?? '', ...$doc['lines'], $facts, isset($doc['button'], $doc['url']) ? "{$doc['button']}:\n{$doc['url']}" : '', ...($doc['after'] ?? []), "--\n".$seller->title().($support === '' ? '' : "\n$support")], fn (string $one): bool => $one !== ''))."\n";
    }

    /** How wide the logo stands in a letter. */
    public static function wide(?object $picture): int
    {
        return $picture === null ? 0 : (int) min(160, $picture->width, 56 * $picture->width / max(1, $picture->height));
    }

    private static function e(string $words): string
    {
        return htmlspecialchars($words, ENT_QUOTES | ENT_SUBSTITUTE | ENT_HTML5, 'UTF-8');
    }
}

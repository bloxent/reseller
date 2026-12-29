<?php

declare(strict_types=1);

namespace Reseller;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\Response;

/** Logos and icons. Drawn anew from their points, so that nothing but a picture is kept. PNG, because every mail program shows it. */
final class Pictures
{
    public function __invoke(string $id): Response
    {
        $data = DB::table('reseller_pictures')->where('id', $id)->value('data') ?? abort(404);

        // The name is the check sum of the picture: a new picture has a new address.
        return new Response((string) base64_decode((string) $data), 200, ['Content-Type' => 'image/png', 'Cache-Control' => 'public, max-age=31536000, immutable', 'X-Content-Type-Options' => 'nosniff', 'Content-Security-Policy' => "default-src 'none'"]);
    }

    public static function url(?string $id): ?string
    {
        return $id === null ? null : "/look-files/$id";
    }

    public static function has(Seller $seller, string $id): bool
    {
        return DB::table('reseller_pictures')->where(['id' => $id, 'seller_id' => $seller->id])->exists();
    }

    /** @return array{id: string, url: string} */
    public static function keep(Seller $seller, ?UploadedFile $file, bool $icon): array
    {
        Customers::may($seller);
        $file !== null && $file->isValid() && $file->getSize() <= 4_194_304 || throw new Refused('picture');
        $bytes = (string) file_get_contents($file->getRealPath());
        $size = @getimagesizefromstring($bytes);
        // Asked before it is unpacked: a small file can hold a picture that fills the memory.
        if ($size === false || ! in_array($size[2], [IMAGETYPE_PNG, IMAGETYPE_JPEG, IMAGETYPE_WEBP], true) || $size[0] < 16 || $size[1] < 16 || $size[0] * $size[1] > 16_000_000) {
            throw new Refused('picture');
        }
        $from = @imagecreatefromstring($bytes) ?: throw new Refused('picture');
        $scale = min(1, ($icon ? 256 : 480) / max($size[0], $size[1]));
        [$wide, $high] = [max(1, (int) round($size[0] * $scale)), max(1, (int) round($size[1] * $scale))];
        // An icon is square: what is not gets its place in the middle of one.
        [$w, $h] = $icon ? [max($wide, $high), max($wide, $high)] : [$wide, $high];
        $to = imagecreatetruecolor($w, $h);
        imagealphablending($to, false);
        imagesavealpha($to, true);
        imagefill($to, 0, 0, (int) imagecolorallocatealpha($to, 0, 0, 0, 127));
        imagecopyresampled($to, $from, intdiv($w - $wide, 2), intdiv($h - $high, 2), 0, 0, $wide, $high, $size[0], $size[1]);
        ob_start();
        imagepng($to, null, 9);
        $data = (string) ob_get_clean();
        DB::table('reseller_pictures')->where('seller_id', $seller->id)->count() < 60 || throw new Refused('pictures_full');
        // With the seller in it: two with the same picture have one each, and none can see that the other has it.
        $id = substr(hash('sha256', "$seller->id\n$data"), 0, 40);
        DB::table('reseller_pictures')->insertOrIgnore(['id' => $id, 'seller_id' => $seller->id, 'width' => $w, 'height' => $h, 'data' => base64_encode($data), 'created_at' => now()->getTimestamp()]);

        return ['id' => $id, 'url' => (string) self::url($id)];
    }

    /** Pictures no shop window shows any more. */
    public static function tidy(): void
    {
        $used = Seller::query()->get(['id', 'look'])->flatMap(fn (Seller $one): array => [$one->look['logo'] ?? null, $one->look['icon'] ?? null])->filter()->all();
        DB::table('reseller_pictures')->where('created_at', '<', now()->getTimestamp() - 86_400)->whereNotIn('id', $used)->delete();
    }
}

<?php

namespace App\Services\Inventory;

use App\Models\DamagedGood;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * Photos of returned / damaged goods. Kept IN THE DATABASE (table damage_photos):
 * the app has no persistent disk on Railway, so files would vanish on every
 * deploy. Every photo is shrunk to at most 1280 px on its longest side and saved
 * as a JPEG (~100–250 KB), which also strips the phone's location data.
 */
class DamagePhotos
{
    public const MAX_SIDE = 1280;

    /** @throws \DomainException */
    public function store(UploadedFile $file, User $by, ?int $returnItemId = null, ?int $damagedGoodId = null): int
    {
        $raw = @file_get_contents($file->getRealPath());
        $img = $raw !== false ? @imagecreatefromstring($raw) : false;
        if (! $img) {
            throw new \DomainException('That file is not a photo we can read (use JPG, PNG or WEBP).');
        }
        $img = $this->upright($img, $raw);

        $w = imagesx($img);
        $h = imagesy($img);
        $scale = min(1, self::MAX_SIDE / max($w, $h));
        if ($scale < 1) {
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $small = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($small, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            [$img, $w, $h] = [$small, $nw, $nh];
        }

        ob_start();
        imagejpeg($img, null, 78);
        $jpeg = ob_get_clean();
        imagedestroy($img);

        $id = DB::table('damage_photos')->insertGetId([
            'return_item_id'  => $returnItemId,
            'damaged_good_id' => $damagedGoodId,
            'mime'            => 'image/jpeg',
            'data'            => DB::raw("decode('" . base64_encode($jpeg) . "', 'base64')"),
            'size'            => strlen($jpeg),
            'width'           => $w,
            'height'          => $h,
            'uploaded_by'     => $by->id,
            'created_at'      => now(),
            'updated_at'      => now(),
        ]);

        return (int) $id;
    }

    /** The JPEG bytes. */
    public function bytes(int $id): ?string
    {
        $row = DB::table('damage_photos')->where('id', $id)->selectRaw("encode(data, 'base64') AS b64")->first();

        return $row ? base64_decode($row->b64) : null;
    }

    /**
     * Who may see a photo: owner / admin, or the shop manager of the shop the
     * return (or the damaged-goods record) belongs to.
     */
    public function canView(User $user, int $id): bool
    {
        if ($user->isOwner() || $user->isAdmin()) {
            return true;
        }
        if (! $user->isShopManager()) {
            return false;
        }
        $row = DB::table('damage_photos as p')
            ->leftJoin('return_items as ri', 'ri.id', '=', 'p.return_item_id')
            ->leftJoin('returns as r', 'r.id', '=', 'ri.return_id')
            ->leftJoin('damaged_goods as d', 'd.id', '=', 'p.damaged_good_id')
            ->where('p.id', $id)
            ->first(['r.shop_id', 'd.location_type', 'd.location_id']);
        if (! $row) {
            return false;
        }
        $shop = $row->shop_id ?? ($row->location_type === 'shop' ? $row->location_id : null);

        return $shop !== null && (int) $shop === (int) $user->location_id;
    }

    /** Phones store photos sideways with an orientation flag: turn the pixels. */
    private function upright(\GdImage $img, string $raw): \GdImage
    {
        if (! function_exists('exif_read_data') || ! str_starts_with($raw, "\xFF\xD8")) {
            return $img;
        }
        $exif = @exif_read_data('data://image/jpeg;base64,' . base64_encode($raw));
        $deg  = match ((int) ($exif['Orientation'] ?? 1)) { 3 => 180, 6 => -90, 8 => 90, default => 0 };

        return $deg ? (imagerotate($img, $deg, 0) ?: $img) : $img;
    }
}

<?php

namespace App\Http\Controllers;

use App\Services\Inventory\DamagePhotos;

/** Serves a damage photo from the database to the people allowed to see it. */
class DamagePhotoController extends Controller
{
    public function show(int $photo, DamagePhotos $photos)
    {
        abort_unless($photos->canView(auth()->user(), $photo), 404);
        $bytes = $photos->bytes($photo);
        abort_if($bytes === null, 404);

        return response($bytes, 200, [
            'Content-Type'           => 'image/jpeg',
            'Cache-Control'          => 'private, max-age=86400',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }
}

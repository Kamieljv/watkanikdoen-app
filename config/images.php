<?php

/*
|--------------------------------------------------------------------------
| Image optimization (App\Services\ImageOptimizer)
|--------------------------------------------------------------------------
|
| Uploaded images are converted to WebP and scaled down to fit within the
| maximum size of their folder (the first segment of the path on the
| public disk). Images are never scaled up. null = no limit on that side.
|
| The maximums are about twice the largest size an image is shown at, so
| they stay sharp on high-density screens.
|
*/

return [

    // WebP quality (0-100)
    'quality' => 80,

    // Folders without their own entry
    'default' => ['width' => 1600, 'height' => 1600],

    'folders' => [
        // Shown at most ~600px wide; 1200px also covers social media previews (og:image)
        'acties' => ['width' => 1200, 'height' => 1200],
        'reports' => ['width' => 1200, 'height' => 1200],
        'referenties' => ['width' => 1200, 'height' => 1200],
        // Logos and avatars are shown as small circles
        'organizers' => ['width' => 400, 'height' => 400],
        'avatars' => ['width' => 400, 'height' => 400],
        // Book covers: portrait, a few hundred pixels wide
        'books' => ['width' => 480, 'height' => null],
        // Link thumbnails are 44px
        'links' => ['width' => 200, 'height' => 200],
    ],

];

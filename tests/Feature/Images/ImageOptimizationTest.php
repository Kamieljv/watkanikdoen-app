<?php

use App\Models\Actie;
use App\Models\Link;
use App\Models\User;
use App\Services\ImageOptimizer;
use Illuminate\Support\Facades\Storage;
use MWGuerra\FileManager\Models\FileSystemItem;

beforeEach(function () {
    Storage::fake('public');
});

/**
 * Write a photo-like test image (gradient with noise) to the public disk.
 */
function storeImage(string $path, int $width, int $height): string
{
    $image = imagecreatetruecolor($width, $height);
    for ($y = 0; $y < $height; $y += 25) {
        for ($x = 0; $x < $width; $x += 25) {
            $color = imagecolorallocate($image, ($x * 255 / $width) % 256, ($y * 255 / $height) % 256, random_int(0, 255));
            imagefilledrectangle($image, $x, $y, $x + 24, $y + 24, $color);
        }
    }

    ob_start();
    match (strtolower(pathinfo($path, PATHINFO_EXTENSION))) {
        'png' => imagepng($image),
        'webp' => imagewebp($image, null, 80),
        'gif' => imagegif($image),
        default => imagejpeg($image, null, 95),
    };
    Storage::disk('public')->put($path, ob_get_clean());

    return $path;
}

function imageSize(string $path): array
{
    return array_slice(getimagesize(Storage::disk('public')->path($path)), 0, 2);
}

function imageItem(string $path): FileSystemItem
{
    return FileSystemItem::create([
        'name' => basename($path),
        'type' => 'file',
        'file_type' => 'image',
        'size' => Storage::disk('public')->size($path),
        'storage_path' => $path,
    ]);
}

describe('ImageOptimizer', function () {

    it('converts to WebP, scales down to the folder maximum and deletes the original', function () {
        storeImage('acties/photo.jpg', 3000, 2000);

        $path = app(ImageOptimizer::class)->optimize('acties/photo.jpg');

        expect($path)->toBe('acties/photo.webp')
            ->and(imageSize($path))->toBe([1200, 800])
            ->and(mime_content_type(Storage::disk('public')->path($path)))->toBe('image/webp');
        Storage::disk('public')->assertMissing('acties/photo.jpg');
    });

    it('limits portrait images by their height', function () {
        storeImage('acties/portrait.jpg', 1000, 3000);

        expect(imageSize(app(ImageOptimizer::class)->optimize('acties/portrait.jpg')))->toBe([400, 1200]);
    });

    it('only limits the width of book covers', function () {
        storeImage('books/cover.png', 960, 1500);

        expect(imageSize(app(ImageOptimizer::class)->optimize('books/cover.png')))->toBe([480, 750]);
    });

    it('uses the default maximum for other folders', function () {
        storeImage('uploads/big.jpg', 4000, 1000);

        expect(imageSize(app(ImageOptimizer::class)->optimize('uploads/big.jpg')))->toBe([1600, 400]);
    });

    it('never scales up', function () {
        storeImage('organizers/logo.png', 120, 120);

        expect(imageSize(app(ImageOptimizer::class)->optimize('organizers/logo.png')))->toBe([120, 120]);
    });

    it('can keep the pixel size', function () {
        storeImage('acties/photo.jpg', 2000, 1000);

        $path = app(ImageOptimizer::class)->optimize('acties/photo.jpg', resize: false);

        expect($path)->toBe('acties/photo.webp')->and(imageSize($path))->toBe([2000, 1000]);
    });

    it('leaves a WebP that is small enough alone', function () {
        storeImage('acties/done.webp', 800, 600);
        $before = Storage::disk('public')->get('acties/done.webp');

        expect(app(ImageOptimizer::class)->optimize('acties/done.webp'))->toBe('acties/done.webp')
            ->and(Storage::disk('public')->get('acties/done.webp'))->toBe($before);
    });

    it('scales down an oversized WebP in place', function () {
        storeImage('acties/big.webp', 2400, 1200);

        expect(app(ImageOptimizer::class)->optimize('acties/big.webp'))->toBe('acties/big.webp')
            ->and(imageSize('acties/big.webp'))->toBe([1200, 600]);
    });

    it('skips GIFs and other files', function (string $path) {
        $path === 'acties/anim.gif' ? storeImage($path, 2000, 2000) : Storage::disk('public')->put($path, '<svg/>');

        expect(app(ImageOptimizer::class)->optimize($path))->toBe($path);
        Storage::disk('public')->assertExists($path);
    })->with(['acties/anim.gif', 'acties/icon.svg']);

    it('does not overwrite another image with the same name', function () {
        storeImage('acties/photo.webp', 300, 300);
        storeImage('acties/photo.png', 2000, 2000);

        $path = app(ImageOptimizer::class)->optimize('acties/photo.png');

        expect($path)->not->toBe('acties/photo.webp')->toEndWith('.webp');
        Storage::disk('public')->assertExists('acties/photo.webp');
    });

});

describe('Optimizing uploads', function () {

    it('optimizes images registered in the file manager', function () {
        storeImage('reports/upload.jpg', 3000, 2000);

        $item = imageItem('reports/upload.jpg');

        expect($item->storage_path)->toBe('reports/upload.webp')
            ->and($item->name)->toBe('upload.webp')
            ->and($item->size)->toBe(Storage::disk('public')->size('reports/upload.webp'))
            ->and(imageSize($item->storage_path))->toBe([1200, 800]);
    });

    it('leaves other files alone', function () {
        Storage::disk('public')->put('uploads/flyer.pdf', '%PDF-1.4');

        $item = FileSystemItem::create([
            'name' => 'flyer.pdf', 'type' => 'file', 'file_type' => 'document', 'size' => 8, 'storage_path' => 'uploads/flyer.pdf',
        ]);

        expect($item->storage_path)->toBe('uploads/flyer.pdf');
    });

    it('optimizes link thumbnails', function () {
        storeImage('links/thumb.png', 800, 800);

        $link = Link::create(['title' => 'Link', 'url' => 'https://example.com', 'thumbnail' => 'links/thumb.png', 'status' => 'ACTIVE']);

        expect($link->thumbnail)->toBe('links/thumb.webp')
            ->and(imageSize($link->thumbnail))->toBe([200, 200]);
    });

});

describe('images:optimize', function () {

    /** An existing image from before optimization: stored without the observer */
    function legacyImage(string $path, int $width, int $height): FileSystemItem
    {
        storeImage($path, $width, $height);

        return FileSystemItem::withoutEvents(fn () => imageItem($path));
    }

    it('reports the savings without changing anything', function () {
        $item = legacyImage('acties/old.jpg', 3000, 2000);

        $this->artisan('images:optimize', ['--dry-run' => true])
            ->expectsOutputToContain('WebP + scaled down')
            ->assertSuccessful();

        expect($item->fresh()->storage_path)->toBe('acties/old.jpg');
        Storage::disk('public')->assertExists('acties/old.jpg');
    });

    it('optimizes existing images and updates every reference', function () {
        $item = legacyImage('acties/old.jpg', 3000, 2000);
        $duplicate = FileSystemItem::withoutEvents(fn () => imageItem('acties/old.jpg'));
        storeImage('links/old.png', 600, 600);
        $link = Link::withoutEvents(fn () => Link::create(['title' => 'L', 'url' => 'https://example.com', 'thumbnail' => 'links/old.png', 'status' => 'ACTIVE']));

        $this->artisan('images:optimize')->assertSuccessful();

        expect($item->fresh()->storage_path)->toBe('acties/old.webp')
            ->and($duplicate->fresh()->storage_path)->toBe('acties/old.webp')
            ->and($item->fresh()->size)->toBe(Storage::disk('public')->size('acties/old.webp'))
            ->and($link->fresh()->thumbnail)->toBe('links/old.webp')
            ->and(imageSize('acties/old.webp'))->toBe([1200, 800]);
        Storage::disk('public')->assertMissing('acties/old.jpg');
    });

    it('keeps the original when a text uses it', function () {
        $item = legacyImage('acties/in-text.jpg', 3000, 2000);
        Actie::factory()->create([
            'user_id' => User::factory()->create()->id,
            'body' => '<p><img src="/storage/acties/in-text.jpg"></p>',
        ]);

        $this->artisan('images:optimize')
            ->expectsOutputToContain('Kept the original of acties/in-text.jpg')
            ->assertSuccessful();

        expect($item->fresh()->storage_path)->toBe('acties/in-text.webp');
        Storage::disk('public')->assertExists('acties/in-text.jpg');
    });

    it('can keep the pixel size and limit to folders', function () {
        $actie = legacyImage('acties/old.jpg', 3000, 2000);
        $avatar = legacyImage('avatars/me.jpg', 1000, 1000);

        $this->artisan('images:optimize', ['--no-resize' => true, '--folder' => ['acties']])->assertSuccessful();

        expect($actie->fresh()->storage_path)->toBe('acties/old.webp')
            ->and(imageSize('acties/old.webp'))->toBe([3000, 2000])
            ->and($avatar->fresh()->storage_path)->toBe('avatars/me.jpg');
    });

});

describe('Card versions', function () {

    it('creates a cropped card version next to acties and referenties images', function () {
        storeImage('acties/photo.jpg', 3000, 2000);

        $path = app(ImageOptimizer::class)->optimize('acties/photo.jpg');

        expect(imageSize('acties/photo.card.webp'))->toBe([800, 400])
            ->and(Storage::disk('public')->size('acties/photo.card.webp'))->toBeLessThan(Storage::disk('public')->size($path));
    });

    it('does not scale small images up for the card version', function () {
        storeImage('referenties/small.jpg', 600, 600);

        app(ImageOptimizer::class)->optimize('referenties/small.jpg');

        // Cropped to the card shape, at most the original size
        expect(imageSize('referenties/small.card.webp'))->toBe([600, 300]);
    });

    it('creates no card version for other folders', function () {
        storeImage('avatars/me.jpg', 1000, 1000);

        app(ImageOptimizer::class)->optimize('avatars/me.jpg');

        Storage::disk('public')->assertMissing('avatars/me.card.webp');
    });

    it('serves the card version, or the full image when there is none', function () {
        $optimizer = app(ImageOptimizer::class);
        storeImage('acties/with.webp', 1200, 800);
        storeImage('acties/without.webp', 1200, 800);
        $optimizer->createVariants('acties/with.webp');

        expect($optimizer->variantUrl('acties/with.webp', 'card'))->toEndWith('/storage/acties/with.card.webp')
            ->and($optimizer->variantUrl('acties/without.webp', 'card'))->toEndWith('/storage/acties/without.webp');
    });

    it('adds the card URL to acties', function () {
        storeImage('acties/upload.jpg', 3000, 2000);
        $actie = Actie::factory()->create(['user_id' => User::factory()->create()->id]);
        $actie->image()->attach(imageItem('acties/upload.jpg')->id);

        $actie = Actie::find($actie->id);

        expect($actie->image_url)->toEndWith('/storage/acties/upload.webp')
            ->and($actie->image_card_url)->toEndWith('/storage/acties/upload.card.webp')
            ->and($actie->toArray())->toHaveKey('image_card_url');
    });

    it('creates the missing card versions of already optimized images with the command', function () {
        storeImage('acties/done.webp', 1000, 600);
        FileSystemItem::withoutEvents(fn () => imageItem('acties/done.webp'));

        $this->artisan('images:optimize', ['--dry-run' => true])
            ->expectsOutputToContain('1 smaller versions')
            ->assertSuccessful();
        Storage::disk('public')->assertMissing('acties/done.card.webp');

        $this->artisan('images:optimize')->assertSuccessful();

        expect(imageSize('acties/done.card.webp'))->toBe([800, 400]);
    });

    it('creates the card version when a report image moves to the acties folder', function () {
        storeImage('reports/report.webp', 1000, 600);

        app(ImageOptimizer::class)->copy('reports/report.webp', 'acties/report.webp');

        Storage::disk('public')->assertExists('reports/report.webp');
        expect(imageSize('acties/report.card.webp'))->toBe([800, 400]);
    });

});

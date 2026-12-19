<?php

use App\Filament\Pages\FileManager;
use App\Models\User;
use App\Services\OrphanedFileCleanup;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use MWGuerra\FileManager\Models\FileSystemItem;

beforeEach(function () {
    Storage::fake('public');
});

/**
 * A file registered in the file manager, without the optimize-on-create observer
 * (the bytes are already on the disk).
 */
function fileItem(string $path, string $fileType = 'image'): FileSystemItem
{
    Storage::disk('public')->put($path, 'bytes-of-' . basename($path));

    return FileSystemItem::withoutEvents(fn () => FileSystemItem::create([
        'name' => basename($path),
        'type' => 'file',
        'file_type' => $fileType,
        'size' => Storage::disk('public')->size($path),
        'storage_path' => $path,
    ]));
}

/**
 * Link an item to a model, like image()->attach() does (file_has_models).
 */
function attachItem(FileSystemItem $item): void
{
    DB::table('file_has_models')->insert([
        'file_id' => $item->id,
        'model_type' => 'App\Models\Actie',
        'model_id' => 1,
    ]);
}

describe('OrphanedFileCleanup', function () {

    it('finds only files that are not linked to any model', function () {
        $orphan = fileItem('acties/orphan.webp');
        $linked = fileItem('acties/linked.webp');
        attachItem($linked);
        FileSystemItem::withoutEvents(fn () => FileSystemItem::create([
            'name' => 'acties', 'type' => 'folder',
        ]));

        $orphans = app(OrphanedFileCleanup::class)->orphanQuery()->pluck('id');

        expect($orphans)->toHaveCount(1)->toContain($orphan->id);
    });

    it('deletes the orphan, its file and its variants, and keeps the rest', function () {
        $orphan = fileItem('acties/orphan.webp');
        // The card variant is written next to the image and is not a FileSystemItem
        Storage::disk('public')->put('acties/orphan.card.webp', 'variant-bytes');
        $expectedFreed = Storage::disk('public')->size('acties/orphan.webp')
            + Storage::disk('public')->size('acties/orphan.card.webp');
        $linked = fileItem('acties/linked.webp');
        attachItem($linked);
        $folder = FileSystemItem::withoutEvents(fn () => FileSystemItem::create([
            'name' => 'acties', 'type' => 'folder',
        ]));

        $result = app(OrphanedFileCleanup::class)->deleteOrphans();

        expect($result['deleted'])->toBe(1)
            ->and($result['freed'])->toBe($expectedFreed)
            ->and($orphan->fresh())->toBeNull()
            ->and($linked->fresh())->not->toBeNull()
            ->and($folder->fresh())->not->toBeNull();

        Storage::disk('public')->assertMissing('acties/orphan.webp');
        Storage::disk('public')->assertMissing('acties/orphan.card.webp');
        Storage::disk('public')->assertExists('acties/linked.webp');
    });

    it('leaves orphans without a file on disk alone as far as the disk is concerned', function () {
        // A dangling row: registered but never uploaded
        $orphan = FileSystemItem::withoutEvents(fn () => FileSystemItem::create([
            'name' => 'missing.webp', 'type' => 'file', 'file_type' => 'image', 'storage_path' => 'acties/missing.webp',
        ]));

        $result = app(OrphanedFileCleanup::class)->deleteOrphans();

        expect($result['deleted'])->toBe(1)
            ->and($result['freed'])->toBe(0)
            ->and($orphan->fresh())->toBeNull();
    });

});

describe('files:delete-orphans', function () {

    it('reports orphans without deleting anything on --dry-run', function () {
        $orphan = fileItem('acties/orphan.webp');

        $this->artisan('files:delete-orphans', ['--dry-run' => true])
            ->expectsOutputToContain('orphan.webp')
            ->expectsOutputToContain('Run without --dry-run to delete them.')
            ->assertSuccessful();

        expect($orphan->fresh())->not->toBeNull();
        Storage::disk('public')->assertExists('acties/orphan.webp');
    });

    it('deletes orphans after confirmation', function () {
        fileItem('acties/orphan.webp');
        Storage::disk('public')->put('acties/orphan.card.webp', 'variant-bytes');

        $this->artisan('files:delete-orphans')
            ->expectsConfirmation('Delete 1 orphaned file(s) and their image variants?', 'yes')
            ->assertSuccessful();

        expect(DB::table('file_system_items')->count())->toBe(0);
        Storage::disk('public')->assertMissing('acties/orphan.webp');
        Storage::disk('public')->assertMissing('acties/orphan.card.webp');
    });

    it('keeps everything when the confirmation is declined', function () {
        $orphan = fileItem('acties/orphan.webp');

        $this->artisan('files:delete-orphans')
            ->expectsConfirmation('Delete 1 orphaned file(s) and their image variants?', 'no')
            ->assertSuccessful();

        expect($orphan->fresh())->not->toBeNull();
        Storage::disk('public')->assertExists('acties/orphan.webp');
    });

    it('reports that there is nothing to do', function () {
        $this->artisan('files:delete-orphans', ['--dry-run' => true])
            ->expectsOutputToContain('No orphaned files.')
            ->assertSuccessful();
    });

});

describe('File manager page', function () {

    beforeEach(function () {
        $this->actingAs(User::factory()->create());
        // Without a request through the panel routes, the page is never registered
        // as a Livewire component under its short name (filament.pages.file-manager)
        Filament\Facades\Filament::getPanel('admin')->register();
    });

    it('deletes the orphaned files when the header action is called', function () {
        $this->actingAs(User::factory()->create());
        fileItem('acties/orphan.webp');
        Storage::disk('public')->put('acties/orphan.card.webp', 'variant-bytes');

        Livewire::test(FileManager::class)
            ->assertActionVisible('deleteOrphanedFiles')
            ->callAction('deleteOrphanedFiles')
            ->assertNotified('Ongekoppelde bestanden verwijderd');

        expect(DB::table('file_system_items')->count())->toBe(0);
        Storage::disk('public')->assertMissing('acties/orphan.webp');
        Storage::disk('public')->assertMissing('acties/orphan.card.webp');
    });

    it('hides the action when there are no orphans', function () {
        $this->actingAs(User::factory()->create());
        $linked = fileItem('acties/linked.webp');
        attachItem($linked);

        Livewire::test(FileManager::class)
            ->assertActionHidden('deleteOrphanedFiles');
    });

});

<?php

namespace App\Console\Commands;

use App\Support\Photo;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

class MakeThumbs extends Command
{
    protected $signature = 'shop:thumbs {--part=1/1 : Do only this share of the photos, e.g. 2/4}';

    protected $description = 'Make the small list copies that product photos are missing';

    public function handle(): int
    {
        [$part, $of] = array_map(intval(...), explode('/', $this->option('part')));
        $disk = Storage::disk('uploads');
        $have = array_flip($disk->files('thumbs'));
        $made = $failed = 0;
        foreach ($disk->files('products') as $i => $path) {
            if ($i % $of === $part - 1 && ! isset($have[Photo::thumb($path)])) {
                Photo::makeThumb($path) ? $made++ : $failed++;
            }
        }
        $this->info("Small photos: {$made} made, {$failed} failed.");

        return $failed ? self::FAILURE : self::SUCCESS;
    }
}

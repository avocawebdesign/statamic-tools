<?php

namespace Avocadesign\StatamicTools\Http\Controllers;

use Avocadesign\StatamicTools\Library\SampleImages;
use Avocadesign\StatamicTools\Site\Samples;
use Illuminate\Http\Response;
use Statamic\Contracts\Assets\Asset as AssetContract;
use Statamic\Facades\Asset;

class SiteImagesController extends SiteController
{
    public function __invoke(): Response
    {
        $this->gate();

        // A site with its own copy of the config may not list the sizes, or only the ones it changes.
        $defaults = (require __DIR__.'/../../../config/statamic-tools.php')['site']['image_sizes'];
        $sizes = array_replace_recursive($defaults, config('statamic-tools.site.image_sizes') ?? []);
        // A portrait photo for a half column is as wide as a landscape one, and taller (2:3).
        $half = $sizes['half'];
        $sizes['portrait'] = [...$half, 'height' => (int) (round($half['width'] * 1.5 / 10) * 10)];

        return $this->page('images', [
            'title' => 'Image sizes',
            'sample_image' => self::photo((int) $sizes['full']['width']),
            'sizes_full' => $sizes['full'],
            'sizes_content' => $sizes['content'],
            'sizes_half' => $sizes['half'],
            'sizes_portrait' => $sizes['portrait'],
        ]);
    }

    /**
     * The photo SITE_SAMPLE_IMAGE names in .env. Otherwise a real landscape photo big enough for full width, which shows
     * blur far better than placeholder artwork, or failing that the placeholder.
     */
    public static function photo(int $width): ?AssetContract
    {
        $named = ltrim((string) config('statamic-tools.sample_image'), '/');
        if ($named !== '' && ($asset = Asset::find("images::{$named}"))?->isImage()) {
            return $asset;
        }

        $path = collect(self::photosFirst(app(SampleImages::class)->choices()))->first(function (string $path) use ($width) {
            $asset = stripos(basename($path), 'placeholder') === false ? Asset::find("images::{$path}") : null;

            return $asset && $asset->width() >= $width && $asset->width() > $asset->height();
        }) ?? Samples::placeholder();

        return $path ? Asset::find("images::{$path}") : null;
    }

    /**
     * The same images with the likely photos first, then PNGs and GIFs, which are mostly graphics, then anything named
     * as a screenshot or logo. Each group keeps the order it came in.
     *
     * @param  array<int, string>  $paths
     * @return array<int, string>
     */
    public static function photosFirst(array $paths): array
    {
        return collect($paths)->sortBy(fn (string $path) => match (true) {
            preg_match('/screen[-_ ]?shot|cleanshot|logo/i', basename($path)) === 1 => 2,
            preg_match('/\.(png|gif)$/i', $path) === 1 => 1,
            default => 0,
        })->values()->all();
    }
}

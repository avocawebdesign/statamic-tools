<?php

namespace Avocadesign\StatamicTools\Http\Controllers;

use Avocadesign\StatamicTools\Library\SampleImages;
use Avocadesign\StatamicTools\Site\Samples;
use Illuminate\Http\Response;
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

    /** A real landscape photo big enough for full width, which shows blur far better than placeholder artwork, or failing that the placeholder. */
    private static function photo(int $width): ?\Statamic\Contracts\Assets\Asset
    {
        $path = collect(app(SampleImages::class)->choices())->first(function (string $path) use ($width) {
            $asset = stripos(basename($path), 'placeholder') === false ? Asset::find("images::{$path}") : null;

            return $asset && $asset->width() >= $width && $asset->width() > $asset->height();
        }) ?? Samples::placeholder();

        return $path ? Asset::find("images::{$path}") : null;
    }
}

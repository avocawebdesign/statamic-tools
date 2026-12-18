<?php

namespace Avocadesign\StatamicTools\Tests\Unit;

use Avocadesign\StatamicTools\Http\Controllers\SiteImagesController;
use Avocadesign\StatamicTools\Library\SampleImages;
use Avocadesign\StatamicTools\Site\Samples;
use Avocadesign\StatamicTools\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\AssetContainer;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

class SiteImagesTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    protected function setUp(): void
    {
        parent::setUp();
        $disk = Storage::fake('images');
        foreach (['code-screenshot.jpg' => 1900, 'chart.png' => 1800, 'team/beach.jpg' => 1700, 'small.jpg' => 300] as $path => $width) {
            $image = imagecreatetruecolor($width, 200);
            ob_start();
            str_ends_with($path, '.png') ? imagepng($image) : imagejpeg($image);
            $disk->put($path, ob_get_clean());
        }
        AssetContainer::make('images')->disk('images')->save();
        Samples::forgetSampleImages();
        $this->app->bind(SampleImages::class, fn () => new SampleImages($disk->path('')));
    }

    protected function tearDown(): void
    {
        Samples::forgetSampleImages();
        parent::tearDown();
    }

    public function test_the_photo_the_site_names_is_used_whatever_its_size(): void
    {
        foreach (['small.jpg', '/small.jpg'] as $named) {
            config(['statamic-tools.sample_image' => $named]);

            $this->assertSame('small.jpg', SiteImagesController::photo(1600)?->path());
        }
    }

    public function test_none_named_or_one_that_is_missing_leaves_the_page_to_pick(): void
    {
        foreach ([null, '', 'gone.jpg'] as $named) {
            config(['statamic-tools.sample_image' => $named]);

            $this->assertSame('team/beach.jpg', SiteImagesController::photo(1600)?->path());
        }
    }

    public function test_likely_photos_come_before_graphics_and_screenshots(): void
    {
        $this->assertSame(
            ['team/beach.jpg', 'hills.webp', 'chart.png', 'Screen Shot 1.png', 'cleanshot-2.jpg', 'our-logo.jpg'],
            SiteImagesController::photosFirst(['Screen Shot 1.png', 'team/beach.jpg', 'cleanshot-2.jpg', 'chart.png', 'hills.webp', 'our-logo.jpg']),
        );
    }
}

<?php

namespace Avocadesign\StatamicTools\Tests\Unit;

use Avocadesign\StatamicTools\Site\Samples;
use Avocadesign\StatamicTools\Tests\TestCase;
use Illuminate\Support\Facades\Storage;
use Statamic\Facades\AssetContainer;
use Statamic\Facades\Collection;
use Statamic\Facades\Entry;
use Statamic\Fields\Field;
use Statamic\Fields\Fields;
use Statamic\Testing\Concerns\PreventsSavingStacheItemsToDisk;

class SamplesTest extends TestCase
{
    use PreventsSavingStacheItemsToDisk;

    public function test_a_table_sample_is_a_list_of_rows_each_with_cells(): void
    {
        $sample = Samples::forField(new Field('table', ['type' => 'table']));

        $this->assertIsArray($sample);
        $this->assertTrue(array_is_list($sample), 'the table fieldtype stores rows as a list, not under a key');
        $this->assertGreaterThanOrEqual(3, count($sample));
        foreach ($sample as $row) {
            $this->assertIsArray($row['cells'] ?? null);
            $this->assertCount(count($sample[0]['cells']), $row['cells'], 'every row has the same number of cells');
        }
    }

    public function test_a_block_heading_names_the_block_and_a_repeated_item_heading_gets_its_own_text(): void
    {
        $fields = new Fields([
            ['handle' => 'heading', 'field' => ['type' => 'text', 'display' => 'Heading']],
            ['handle' => 'sub_heading', 'field' => ['type' => 'text', 'display' => 'Sub heading']],
            ['handle' => 'cards', 'field' => ['type' => 'grid', 'fields' => [['handle' => 'title', 'field' => ['type' => 'text']]]]],
        ]);

        $named = Samples::forFields($fields, [], 'Cards block');

        $this->assertSame('Cards block preview', $named['heading']);
        $this->assertStringNotContainsString('Cards block', $named['sub_heading']);
        $this->assertSame('A short heading', $named['cards'][0]['title'], 'a heading inside a repeated item gets the item text');
        $this->assertSame('A sample heading for this section', Samples::forFields($fields)['heading']);
    }

    public function test_side_by_side_text_areas_get_different_text_and_the_first_runs_longer(): void
    {
        $column = fn () => ['type' => 'group', 'fields' => [['handle' => 'article', 'field' => ['type' => 'bard']]]];
        $sample = Samples::forFields(new Fields([
            ['handle' => 'left_column', 'field' => $column()],
            ['handle' => 'right_column', 'field' => $column()],
        ]));
        $text = fn (array $doc) => implode('', array_column($doc[0]['content'], 'text'));

        $left = $text($sample['left_column']['article']);
        $right = $text($sample['right_column']['article']);
        $this->assertNotSame($left, $right);
        $this->assertGreaterThan(strlen($right), strlen($left));

        $single = Samples::forFields(new Fields([['handle' => 'article', 'field' => ['type' => 'bard']]]));
        $this->assertSame(Samples::bardParagraphs(), $single['article'], 'a lone text area keeps the standard paragraph');
    }

    public function test_a_repeating_field_samples_three_items_with_their_own_text_and_a_nested_repeat_samples_one(): void
    {
        $button = ['fields' => [['handle' => 'label', 'field' => ['type' => 'text', 'display' => 'Label']]]];
        $card = ['fields' => [
            ['handle' => 'heading', 'field' => ['type' => 'text', 'display' => 'Heading']],
            ['handle' => 'buttons', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['button' => $button]]]]],
        ]];
        $cards = fn (array $extra = []) => new Fields([['handle' => 'cards', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['card' => $card]]], ...$extra]]]);

        $sample = Samples::forFields($cards());
        $this->assertCount(3, $sample['cards']);
        $this->assertCount(3, array_unique(array_column($sample['cards'], 'heading')), 'each card has its own heading');
        $this->assertCount(1, $sample['cards'][0]['buttons'], 'a repeat inside an item samples one');

        $this->assertCount(2, Samples::forFields($cards(['max_sets' => 2]))['cards'], 'the field maximum wins');
        $this->assertCount(4, Samples::forFields($cards(['min_sets' => 4]))['cards'], 'the field minimum wins');

        $buttons = Samples::forFields(new Fields([['handle' => 'buttons', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['button' => $button]]]]]]));
        $this->assertCount(1, $buttons['buttons'], 'buttons read as one call to action');
    }

    public function test_a_checkboxes_sample_ticks_every_option(): void
    {
        $field = new Field('display_contacts', ['type' => 'checkboxes', 'options' => [
            ['key' => 'phone', 'value' => 'Phone'],
            ['key' => 'email', 'value' => 'Email'],
            ['key' => 'address', 'value' => 'Address'],
        ]]);

        $this->assertSame(['phone', 'email', 'address'], Samples::forField($field), 'the preview shows everything the field can add');
    }

    public function test_an_entries_field_samples_published_entries_up_to_its_own_limit(): void
    {
        Collection::make('plans')->save();
        foreach (['a' => true, 'b' => false, 'c' => true, 'd' => true, 'e' => true] as $id => $published) {
            Entry::make()->collection('plans')->id($id)->slug($id)->published($published)->data(['title' => $id])->save();
        }
        $sample = fn (array $config) => Samples::forField(new Field('plans', ['type' => 'entries', ...$config]));

        $this->assertSame(['a', 'c', 'd'], $sample(['collections' => ['plans']]), 'the draft is left out');
        $this->assertSame(['a', 'c'], $sample(['collections' => ['plans'], 'max_items' => 2]));
        $this->assertSame('a', $sample(['collections' => ['plans'], 'max_items' => 1]));
        $this->assertSame([], $sample(['collections' => ['gone']]));
        $this->assertNull($sample(['max_items' => 1]), 'a link field names no collection');
    }

    public function test_icon_fields_get_icons_and_an_image_or_icon_field_only_when_asked(): void
    {
        $this->iconContainer();
        $fields = new Fields([['handle' => 'cards', 'field' => ['type' => 'replicator', 'sets' => ['main' => ['sets' => ['card' => ['fields' => [
            ['handle' => 'icon_image', 'field' => ['type' => 'assets', 'container' => 'images', 'max_files' => 1]],
            ['handle' => 'card_image', 'field' => ['type' => 'assets', 'container' => 'images', 'max_files' => 1, 'display' => 'Card Image / Icon']],
        ]]]]]]]]);

        $sample = Samples::forFields($fields);
        $this->assertSame(['icons/a.svg', 'icons/b.svg', 'icons/a.svg'], array_column($sample['cards'], 'icon_image'));
        $this->assertNotContains('icons/a.svg', array_column($sample['cards'], 'card_image'));
        $this->assertSame(['icons/a.svg', 'icons/b.svg', 'icons/a.svg'], array_column(Samples::withIcons($fields, $sample)['cards'], 'card_image'));
    }

    public function test_a_text_field_that_offers_pins_samples_them_and_one_without_icons_to_show_does_not(): void
    {
        config(['statamic.bard_texstyle.pins.icon.fields' => ['src' => ['type' => 'assets', 'container' => 'images']]]);
        $field = new Field('summary', ['type' => 'bard', 'bts_pins' => ['icon']]);
        $this->assertSame(Samples::bardParagraphs(), Samples::forField($field));

        $this->iconContainer();
        $pins = array_values(array_filter(Samples::forField($field)[0]['content'], fn (array $node) => $node['type'] === 'btsPin'));
        $this->assertCount(3, $pins);
        $this->assertSame(['type' => 'icon', 'src' => 'icons/a.svg'], $pins[0]['attrs']['values']);
    }

    private function iconContainer(): void
    {
        $disk = Storage::fake('images');
        foreach (['icons/a.svg', 'icons/b.svg', 'logo.svg'] as $path) {
            $disk->put($path, '<svg xmlns="http://www.w3.org/2000/svg"/>');
        }
        AssetContainer::make('images')->disk('images')->save();
    }
}

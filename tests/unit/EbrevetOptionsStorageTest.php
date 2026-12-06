<?php

namespace Tests\Unit;

use App\Libraries\EbrevetOptions;
use Tests\Support\AppTestCase;

/**
 * Storing and editing eBrevet options (Libraries/EbrevetOptions.php): column
 * decode/encode, organizer form input, the joined-row mapping and form fields.
 * Intent 0003, AC1-AC4 and AC6.
 */
final class EbrevetOptionsStorageTest extends AppTestCase
{
    private EbrevetOptions $opts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->opts = new EbrevetOptions();
    }

    // AC1 (intent 0003)
    public function testDecodeValidObject(): void
    {
        $this->assertSame(
            ['proximity_radius' => 300, 'start_codes_disabled' => true],
            $this->opts->decode('{"proximity_radius":300,"start_codes_disabled":true}')
        );
        $this->assertSame(['ignore_open_close_times' => false], $this->opts->decode('{"ignore_open_close_times":false}'));
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function badColumnValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'whitespace' => ['   '],
            'invalid json' => ['{"proximity_radius":'],
            'not json' => ['proximity_radius=300'],
            'json array' => ['[300, true]'],
            'empty json array' => ['[]'],
            'json string' => ['"proximity_radius"'],
            'json number' => ['300'],
            'json true' => ['true'],
            'json null' => ['null'],
            'empty object' => ['{}'],
            'only unknown' => ['{"bogus":1}'],
            'only invalid values' => ['{"proximity_radius":"300","start_codes_disabled":1}'],
            'non-string input' => [42],
            'array input' => [['proximity_radius' => 300]],
        ];
    }

    // AC1 (intent 0003)
    #[\PHPUnit\Framework\Attributes\DataProvider('badColumnValues')]
    public function testDecodeBadValuesGiveNoOptionsAndNeverThrow(mixed $text): void
    {
        $this->assertSame([], $this->opts->decode($text));
    }

    // AC1 (intent 0003)
    public function testDecodeKeepsValidEntriesBesideInvalidOnes(): void
    {
        $text = '{"bogus":true,"proximity_radius":0,"start_codes_disabled":true,'
            . '"ignore_open_close_times":"yes"}';
        $this->assertSame(['start_codes_disabled' => true], $this->opts->decode($text));

        $text = '{"proximity_radius":250,"ignore_open_close_times":null,"start_codes_disabled":"1"}';
        $this->assertSame(['proximity_radius' => 250], $this->opts->decode($text));

        // a float radius is not a whole number of metres
        $this->assertSame([], $this->opts->decode('{"proximity_radius":300.5}'));
    }

    // AC2 (intent 0003)
    public function testEncodeKeepsOnlyValidOptions(): void
    {
        $this->assertSame(
            '{"proximity_radius":300,"start_codes_disabled":true}',
            $this->opts->encode(['proximity_radius' => 300, 'start_codes_disabled' => true, 'bogus' => 1])
        );
        $this->assertSame('{"ignore_open_close_times":false}', $this->opts->encode(['ignore_open_close_times' => false]));
    }

    // AC2 (intent 0003)
    public function testEncodeReturnsNullWhenNothingValidRemains(): void
    {
        $this->assertNull($this->opts->encode([]));
        $this->assertNull($this->opts->encode(null));
        $this->assertNull($this->opts->encode('{"proximity_radius":300}'));
        $this->assertNull($this->opts->encode(['bogus' => true, 'proximity_radius' => -5]));
        $this->assertNull($this->opts->encode(['proximity_radius' => null]));
    }

    /**
     * @return array<string, array{0: array<mixed>, 1: array<string, int|bool>}>
     */
    public static function roundTrips(): array
    {
        return [
            'all set' => [
                ['proximity_radius' => 300, 'ignore_open_close_times' => true, 'start_codes_disabled' => false],
                ['proximity_radius' => 300, 'ignore_open_close_times' => true, 'start_codes_disabled' => false],
            ],
            'mixed valid and invalid' => [
                ['proximity_radius' => '300', 'start_codes_disabled' => false, 'x' => 1, 'ignore_open_close_times' => 1],
                ['start_codes_disabled' => false],
            ],
            'nothing valid' => [['proximity_radius' => 0], []],
        ];
    }

    // AC2 (intent 0003)
    /**
     * @param array<mixed> $x
     * @param array<string, int|bool> $valid
     */
    #[\PHPUnit\Framework\Attributes\DataProvider('roundTrips')]
    public function testRoundTripKeepsValidPartAndTypes(array $x, array $valid): void
    {
        $back = $this->opts->decode($this->opts->encode($x));
        $this->assertSame($valid, $back);
        foreach ($back as $name => $value) {
            $this->assertSame(EbrevetOptions::OPTIONS[$name] === 'radius' ? 'integer' : 'boolean', gettype($value));
        }
    }

    // AC3 (intent 0003)
    public function testFromFormConvertsRadiusAndFlags(): void
    {
        $input = ['proximity_radius' => '300', 'ignore_open_close_times' => '1', 'start_codes_disabled' => '0'];
        $this->assertSame([], $this->opts->validate_form($input));
        $this->assertSame(
            ['proximity_radius' => 300, 'ignore_open_close_times' => true, 'start_codes_disabled' => false],
            $this->opts->from_form($input)
        );
        $this->assertSame(['proximity_radius' => 300], $this->opts->from_form(['proximity_radius' => ' 300 ']));
    }

    // AC3 (intent 0003)
    public function testBlankMeansNotSet(): void
    {
        $input = ['proximity_radius' => '', 'ignore_open_close_times' => '', 'start_codes_disabled' => ''];
        $this->assertSame([], $this->opts->validate_form($input));
        $this->assertSame([], $this->opts->from_form($input));
        $this->assertSame([], $this->opts->from_form([]));
        $this->assertNull($this->opts->encode($this->opts->from_form($input)));

        $this->assertSame(['start_codes_disabled' => true], $this->opts->from_form(['start_codes_disabled' => '1']));
    }

    // AC3 (intent 0003)
    public function testExplicitNoFlagIsKeptAsFalseAndOverridesRegionTrue(): void
    {
        $event = $this->opts->from_form(['start_codes_disabled' => '0']);
        $this->assertSame(['start_codes_disabled' => false], $event);
        $this->assertSame('{"start_codes_disabled":false}', $this->opts->encode($event));

        $region = ['start_codes_disabled' => true];
        $this->assertSame(['start_codes_disabled' => false], $this->opts->resolve($region, $event));
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function badRadii(): array
    {
        return [
            'non-numeric' => ['abc'],
            'zero' => ['0'],
            'zeros' => ['000'],
            'negative' => ['-5'],
            'decimal' => ['300.5'],
            'exponent' => ['3e2'],
            'with unit' => ['300m'],
            'huge' => ['99999999999999999999'],
        ];
    }

    // AC3 (intent 0003)
    #[\PHPUnit\Framework\Attributes\DataProvider('badRadii')]
    public function testBadRadiusIsReportedAndNotSaved(string $radius): void
    {
        $input = ['proximity_radius' => $radius, 'start_codes_disabled' => '1'];
        $errors = $this->opts->validate_form($input);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Proximity radius', $errors[0]);
        $this->assertArrayNotHasKey('proximity_radius', $this->opts->from_form($input));

        // the Crud save hook refuses to save the form
        $state = (object)['data' => ['name' => 'Hilly 200', 'ebrevet_options' => $input]];
        $this->assertFalse($this->opts->before_save($state));
    }

    // AC3 (intent 0003)
    public function testBadFlagValueIsReported(): void
    {
        $errors = $this->opts->validate_form(['ignore_open_close_times' => 'yes']);
        $this->assertCount(1, $errors);
        $this->assertStringContainsString('Ignore open/close times', $errors[0]);
        $this->assertSame([], $this->opts->from_form(['ignore_open_close_times' => 'yes']));

        $this->assertCount(1, $this->opts->validate_form(['start_codes_disabled' => ['1']]));
    }

    // AC3 (intent 0003)
    public function testSaveHookStoresJsonOrNull(): void
    {
        $state = (object)['data' => [
            'name' => 'Hilly 200',
            'ebrevet_options' => ['proximity_radius' => '300', 'ignore_open_close_times' => '', 'start_codes_disabled' => '0'],
        ]];
        $result = $this->opts->before_save($state);
        $this->assertSame('{"proximity_radius":300,"start_codes_disabled":false}', $result->data['ebrevet_options']);
        $this->assertSame('Hilly 200', $result->data['name']);

        $state = (object)['data' => ['ebrevet_options' => ['proximity_radius' => '', 'start_codes_disabled' => '']]];
        $this->assertNull($this->opts->before_save($state)->data['ebrevet_options']);

        // text (for example from a form without the option fields) is cleaned, not trusted
        $state = (object)['data' => ['ebrevet_options' => '{"proximity_radius":50,"bogus":1}']];
        $this->assertSame('{"proximity_radius":50}', $this->opts->before_save($state)->data['ebrevet_options']);

        // a save that does not post the field leaves it alone
        $state = (object)['data' => ['name' => 'Hilly 200']];
        $this->assertSame(['name' => 'Hilly 200'], $this->opts->before_save($state)->data);
    }

    // AC4 (intent 0003)
    public function testPublishInputFromJoinedRow(): void
    {
        $row = [
            'event_id' => 42,
            // event.* then region.* leaves the region's value under the bare name
            'ebrevet_options' => '{"proximity_radius":300}',
            EbrevetOptions::REGION_COLUMN_ALIAS => '{"proximity_radius":300}',
            EbrevetOptions::EVENT_COLUMN_ALIAS => '{"start_codes_disabled":true}',
        ];
        $this->assertSame([
            'region_ebrevet_options' => ['proximity_radius' => 300],
            'event_ebrevet_options' => ['start_codes_disabled' => true],
        ], $this->opts->publish_input($row));

        $empty = ['region_ebrevet_options' => [], 'event_ebrevet_options' => []];
        $this->assertSame($empty, $this->opts->publish_input([
            EbrevetOptions::REGION_COLUMN_ALIAS => null,
            EbrevetOptions::EVENT_COLUMN_ALIAS => null,
        ]));
        $this->assertSame($empty, $this->opts->publish_input([]));
        $this->assertSame($empty, $this->opts->publish_input([EbrevetOptions::EVENT_COLUMN_ALIAS => 'not json']));
        $this->assertSame($empty, $this->opts->publish_input(null));
    }

    // AC6 (intent 0003)
    public function testFormFieldsComeFromOptions(): void
    {
        $fields = $this->opts->form_fields();

        $this->assertSame(array_keys(EbrevetOptions::OPTIONS), array_column($fields, 'name'));
        $byName = array_column($fields, null, 'name');

        $this->assertSame('Proximity radius (m)', $byName['proximity_radius']['label']);
        $this->assertNull($byName['proximity_radius']['values']);

        $this->assertSame('Ignore open/close times', $byName['ignore_open_close_times']['label']);
        $this->assertSame('Disable start codes', $byName['start_codes_disabled']['label']);
        foreach (['ignore_open_close_times', 'start_codes_disabled'] as $flag) {
            $this->assertSame(['' => 'Not set', '1' => 'Yes', '0' => 'No'], $byName[$flag]['values']);
        }
    }

    // AC6 (intent 0003)
    public function testFormHtmlRendersEveryFieldWithStoredValues(): void
    {
        $html = $this->opts->form_html('{"proximity_radius":300,"start_codes_disabled":false}');

        foreach (array_keys(EbrevetOptions::OPTIONS) as $name) {
            $this->assertStringContainsString("name='ebrevet_options[$name]'", $html);
        }
        $this->assertStringContainsString("type='number' min='1' step='1' id='ebrevet_options_proximity_radius' name='ebrevet_options[proximity_radius]' value='300'", $html);
        $this->assertStringContainsString("<option value='0' selected>No</option>", $html);
        $this->assertMatchesRegularExpression(
            "~<select id='ebrevet_options_ignore_open_close_times'[^>]*><option value='' selected>Not set</option>~",
            $html
        );
        $this->assertStringContainsString('Proximity radius (m)', $html);

        // empty column: everything not set
        $html = $this->opts->form_html(null);
        $this->assertStringContainsString("name='ebrevet_options[proximity_radius]' value=''", $html);
        $this->assertSame(2, substr_count($html, "<option value='' selected>Not set</option>"));

        // form values round trip through from_form
        $stored = '{"proximity_radius":300,"ignore_open_close_times":true,"start_codes_disabled":false}';
        $this->assertSame($stored, $this->opts->encode($this->opts->from_form($this->opts->form_values($stored))));
    }

    // AC6 (intent 0003)
    public function testCrudControllersAddNoOptionNamesOfTheirOwn(): void
    {
        foreach (['Controllers/RegionCrud.php', 'Controllers/EventsCrud.php'] as $file) {
            $source = (string) file_get_contents(APPPATH . $file);
            $this->assertStringContainsString('form_html(', $source, $file);
            $this->assertStringContainsString('before_save(', $source, $file);
            foreach (array_keys(EbrevetOptions::OPTIONS) as $name) {
                $this->assertStringNotContainsString($name, $source, "$file names option $name");
            }
        }
    }
}

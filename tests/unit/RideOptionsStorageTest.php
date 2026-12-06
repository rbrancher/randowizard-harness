<?php

namespace Tests\Unit;

use App\Libraries\RideOptions;
use Tests\Support\AppTestCase;

/**
 * Storing and editing ride options (Libraries/RideOptions.php). Each option is its own
 * nullable column on `region` and `event`, named like the option. Covers reading column
 * values, the joined-row select list and mapping, and the editing form fields.
 * Intent 0003, AC1-AC4 and AC6, as refined on PR 10 (separate columns, not tied to eBrevet).
 */
final class RideOptionsStorageTest extends AppTestCase
{
    private RideOptions $opts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->opts = new RideOptions();
    }

    // AC1 (intent 0003): column values become typed options
    public function testFromColumnsReadsTypedValues(): void
    {
        // as MySQL returns them: strings
        $row = ['proximity_radius' => '300', 'ignore_open_close_times' => '0', 'start_codes_disabled' => '1'];
        $this->assertSame(
            ['proximity_radius' => 300, 'ignore_open_close_times' => false, 'start_codes_disabled' => true],
            $this->opts->from_columns($row)
        );
        // as a native-typed driver returns them: ints
        $row = ['proximity_radius' => 250, 'ignore_open_close_times' => 1, 'start_codes_disabled' => 0];
        $this->assertSame(
            ['proximity_radius' => 250, 'ignore_open_close_times' => true, 'start_codes_disabled' => false],
            $this->opts->from_columns($row)
        );
        // under a prefix
        $this->assertSame(
            ['start_codes_disabled' => true],
            $this->opts->from_columns(['event_start_codes_disabled' => '1', 'start_codes_disabled' => '0'], 'event_')
        );
    }

    /**
     * @return array<string, array{0: mixed}>
     */
    public static function unsetOrBadColumnValues(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'whitespace' => ['   '],
            'hex' => ['0x1'],
            'negative' => ['-5'],
            'decimal' => ['300.5'],
            'float' => [300.5],
            'word' => ['yes'],
            'array' => [[1]],
            'huge' => ['99999999999999999999'],
        ];
    }

    // AC1 (intent 0003): NULL and bad values are not set and never throw
    #[\PHPUnit\Framework\Attributes\DataProvider('unsetOrBadColumnValues')]
    public function testUnsetOrBadColumnValuesGiveNoOption(mixed $value): void
    {
        $row = array_fill_keys(array_keys(RideOptions::OPTIONS), $value);
        $this->assertSame([], $this->opts->from_columns($row));
    }

    // AC1 (intent 0003)
    public function testBadValuesBesideValidOnesAreDropped(): void
    {
        $row = ['proximity_radius' => '0', 'ignore_open_close_times' => '2', 'start_codes_disabled' => '1', 'bogus' => '1'];
        $this->assertSame(['start_codes_disabled' => true], $this->opts->from_columns($row));
        $this->assertSame([], $this->opts->from_columns([]));
        $this->assertSame([], $this->opts->from_columns(null));
    }

    // AC2 (intent 0003): each option is stored in its own column, named like the option,
    // on both tables; the joined event row adds them again under prefixes
    public function testSelectSqlAliasesEveryOptionColumnOfBothTables(): void
    {
        $sql = RideOptions::select_sql();
        foreach (array_keys(RideOptions::OPTIONS) as $name) {
            $this->assertStringContainsString("event.$name as event_$name", $sql);
            $this->assertStringContainsString("region.$name as region_$name", $sql);
        }
        $this->assertSame(2 * count(RideOptions::OPTIONS) - 1, substr_count($sql, ','));

        $source = (string) file_get_contents(APPPATH . 'Models/Event.php');
        $this->assertSame(2, substr_count($source, 'RideOptions::select_sql()'), 'getEvent and getEventsForClub');
    }

    // AC3 (intent 0003): an explicit "No" is kept as false and overrides a region "Yes";
    // blank means not set and inherits
    public function testExplicitNoOverridesRegionYesAndBlankInherits(): void
    {
        $row = [
            'region_start_codes_disabled' => '1', 'event_start_codes_disabled' => '0',
            'region_proximity_radius' => '300', 'event_proximity_radius' => null,
        ];
        $in = $this->opts->publish_input($row);
        $this->assertSame(['start_codes_disabled' => false], $in['event_ride_options']);
        $this->assertSame(
            ['proximity_radius' => 300, 'start_codes_disabled' => false],
            $this->opts->resolve($in['region_ride_options'], $in['event_ride_options'])
        );
    }

    // AC3 (intent 0003): server-side validation rules, applied by the Crud's setRule()
    public function testFormRulesRejectBadRadiusAndFlags(): void
    {
        $byName = array_column($this->opts->form_fields(), null, 'name');
        $this->assertSame(
            'permit_empty|is_natural_no_zero|less_than_equal_to[' . RideOptions::MAX_RADIUS . ']',
            $byName['proximity_radius']['rules']
        );
        foreach (['ignore_open_close_times', 'start_codes_disabled'] as $flag) {
            $this->assertSame('permit_empty|in_list[0,1]', $byName[$flag]['rules']);
        }
        // the largest radius a form may save reads back
        $this->assertSame(['proximity_radius' => RideOptions::MAX_RADIUS],
            $this->opts->from_columns(['proximity_radius' => (string) RideOptions::MAX_RADIUS]));
    }

    // AC4 (intent 0003)
    public function testPublishInputFromJoinedRow(): void
    {
        $row = [
            'event_id' => 42,
            // event.* then region.* leaves the region's value under the bare name
            'proximity_radius' => '300',
            'region_proximity_radius' => '300',
            'event_proximity_radius' => null,
            'region_start_codes_disabled' => null,
            'event_start_codes_disabled' => '1',
        ];
        $this->assertSame([
            'region_ride_options' => ['proximity_radius' => 300],
            'event_ride_options' => ['start_codes_disabled' => true],
        ], $this->opts->publish_input($row));

        $empty = ['region_ride_options' => [], 'event_ride_options' => []];
        $this->assertSame($empty, $this->opts->publish_input([]));
        $this->assertSame($empty, $this->opts->publish_input(['event_proximity_radius' => 'abc']));
        $this->assertSame($empty, $this->opts->publish_input(null));
    }

    // AC6 (intent 0003)
    public function testFormFieldsComeFromOptions(): void
    {
        $fields = $this->opts->form_fields();

        $this->assertSame(array_keys(RideOptions::OPTIONS), array_column($fields, 'name'));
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
    public function testFieldHtmlShowsStoredValues(): void
    {
        $html = $this->opts->field_html('proximity_radius', '300');
        $this->assertStringContainsString("type='number'", $html);
        $this->assertStringContainsString("name='proximity_radius' value='300'", $html);
        $this->assertStringContainsString("name='proximity_radius' value=''", $this->opts->field_html('proximity_radius', null));

        // a stored 0 shows as "No", not as blank (re-saving must not clear it)
        $html = $this->opts->field_html('start_codes_disabled', '0');
        $this->assertStringContainsString("name='start_codes_disabled'", $html);
        $this->assertStringContainsString("<option value='0' selected>No</option>", $html);
        $this->assertSame(1, substr_count($html, ' selected'));
        $this->assertStringContainsString("<option value='1' selected>Yes</option>", $this->opts->field_html('start_codes_disabled', 1));
        $this->assertStringContainsString("<option value='' selected>Not set</option>", $this->opts->field_html('ignore_open_close_times', null));

        $this->assertSame('', $this->opts->field_html('bogus', '1'));

        $this->assertSame('No', $this->opts->field_text('start_codes_disabled', '0'));
        $this->assertSame('Not set', $this->opts->field_text('ignore_open_close_times', null));
        $this->assertSame('300', $this->opts->field_text('proximity_radius', '300'));
        $this->assertSame('Not set', $this->opts->field_text('proximity_radius', null));
    }

    // AC6 (intent 0003)
    public function testAddCrudFieldsRegistersEveryOption(): void
    {
        $crud = new class {
            /** @var array<string, array<string, mixed>> */
            public array $calls = [];
            /** @param array<mixed> $args */
            public function __call(string $method, array $args): self
            {
                $this->calls[$method][$args[0]] = $args[1] ?? null;
                return $this;
            }
        };
        $this->opts->add_crud_fields($crud);

        foreach (RideOptions::LABELS as $name => $label) {
            $this->assertSame($label, $crud->calls['displayAs'][$name]);
            $this->assertSame($label, $crud->calls['setRule'][$name]);
            foreach (['callbackAddField', 'callbackEditField', 'callbackCloneField', 'callbackReadField'] as $m) {
                $this->assertIsCallable($crud->calls[$m][$name], "$m $name");
            }
        }
        $this->assertStringContainsString("<option value='0' selected>No</option>",
            ($crud->calls['callbackEditField']['start_codes_disabled'])('0', 42));
        $this->assertStringContainsString("value=''", ($crud->calls['callbackAddField']['proximity_radius'])());
    }

    // AC6 (intent 0003)
    public function testCrudControllersAddNoOptionNamesOfTheirOwn(): void
    {
        foreach (['Controllers/RegionCrud.php', 'Controllers/EventsCrud.php'] as $file) {
            $source = (string) file_get_contents(APPPATH . $file);
            $this->assertStringContainsString('add_crud_fields(', $source, $file);
            foreach (array_keys(RideOptions::OPTIONS) as $name) {
                $this->assertStringNotContainsString($name, $source, "$file names option $name");
            }
        }
    }

    // PR 10 review: the options are not tied to eBrevet in storage or code names
    public function testStorageAndCodeAreNotNamedForEbrevet(): void
    {
        foreach (['Libraries/RideOptions.php', 'Controllers/RegionCrud.php', 'Controllers/EventsCrud.php',
            'Controllers/EventProcessor.php', 'Models/Event.php'] as $file) {
            $source = (string) file_get_contents(APPPATH . $file);
            $this->assertStringNotContainsString('EbrevetOptions', $source, $file);
            $this->assertDoesNotMatchRegularExpression('/(region|event|control)_ebrevet_options/', $source, $file);
        }
        $this->assertFileDoesNotExist(APPPATH . 'Libraries/EbrevetOptions.php');
    }
}

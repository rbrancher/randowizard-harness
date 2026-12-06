<?php

namespace Tests\Unit;

use App\Controllers\EventLister;
use App\Libraries\RideOptions;
use App\Libraries\Rwgps;
use Tests\Support\AppTestCase;

/**
 * Per-control Ride options read from the Ride with GPS control description.
 * Intent 0004, AC1-AC7.
 *
 * EventProcessor::get_event_data() needs the database, so the attribute to
 * control_ride_options mapping it uses is RideOptions::control_options(), tested here
 * on the controls Rwgps::extract_controles() returns for a fixture route (no network).
 * The published array and signature are checked through published_edata() and
 * sign_json() as in intents 0002 and 0003.
 */
final class RideOptionsControlsTest extends AppTestCase
{
    private const SECRET = 'harness-test-secret';

    private RideOptions $opts;

    protected function setUp(): void
    {
        parent::setUp();
        // Rwgps refers to the class as "units"; load it so that resolves on a
        // case-sensitive filesystem when this file runs on its own.
        class_exists(\App\Libraries\Units::class);
        $this->opts = new RideOptions();
    }

    // ---------------------------------------------------------------- fixtures

    /**
     * A minimal RWGPS route array: three controls (start, middle, finish) on a 200 km
     * route, plus one ordinary cue. $descriptions are the control descriptions.
     *
     * @param array{0:string,1:string,2:string} $descriptions
     * @return array<string, mixed>
     */
    private static function route(array $descriptions): array
    {
        $track = [];
        for ($i = 0; $i < 5; $i++) {
            $track[] = ['x' => -75.0, 'y' => 40.0, 'e' => 100.0 + $i, 'd' => $i * 50000.0];
        }
        return [
            'distance' => 200000.0,
            'track_points' => $track,
            'course_points' => [
                ['i' => 0, 't' => 'Control', 'n' => 'Start', 'd' => 0.0, 'x' => -75.2, 'y' => 40.7, 'description' => $descriptions[0]],
                ['i' => 1, 't' => 'Right', 'n' => 'Turn right', 'd' => 50000.0, 'x' => -75.3, 'y' => 40.8],
                ['i' => 2, 't' => 'Control', 'n' => 'Cafe', 'd' => 100000.0, 'x' => -75.5, 'y' => 40.9, 'description' => $descriptions[1]],
                ['i' => 4, 't' => 'Control', 'n' => 'Finish', 'd' => 200000.0, 'x' => -75.2, 'y' => 40.7, 'description' => $descriptions[2]],
            ],
        ];
    }

    private const START = '#name=Start #address=1 Main St #style=staffed';
    private const MIDDLE = '#name=Cafe #address=2 Elm St #style=merchant';
    private const FINISH = '#name=Finish #address=1 Main St #style=staffed';

    /**
     * @return array{0: list<array<string, mixed>>, 1: list<string>}
     */
    private static function extract(string $start, string $middle, string $finish): array
    {
        return (new Rwgps())->extract_controles(self::route([$start, $middle, $finish]));
    }

    /**
     * Published event fixture (as in RideOptionsFeedTest), three controls.
     *
     * @return array<string, mixed>
     */
    private static function eventData(): array
    {
        return [
            'event_code' => '938017-42',
            'event_name' => 'Hilly 200',
            'event_type' => 'brm',
            'distance' => 200,
            'gravel_distance' => 0,
            'sanction' => 'acp',
            'start_city' => 'Easton',
            'start_state' => 'PA',
            'cue_version' => 3,
            'club_acp_code' => '938017',
            'checkin_post_url' => 'https://example.test/post_checkin',
            'event_info_url' => 'https://example.test/event_info/938017-42',
            'checkin_status_url' => 'https://example.test/checkin_status/938017-42',
            'organizer_name' => 'Ann Organizer',
            'organizer_phone' => '555-0100',
            'start_time_window' => null,
            'controls' => [
                [
                    'dist_mi' => 0.0, 'dist_km' => 0.0, 'long' => -75.2, 'lat' => 40.7,
                    'name' => 'Start', 'style' => 'staffed', 'address' => '1 Main St',
                    'timed' => 'yes', 'open' => '2027-05-01T10:00:00+00:00', 'close' => '2027-05-01T11:00:00+00:00',
                ],
                [
                    'dist_mi' => 62.1, 'dist_km' => 100.0, 'long' => -75.5, 'lat' => 40.9,
                    'name' => 'Cafe', 'style' => 'merchant', 'address' => '2 Elm St',
                    'timed' => 'yes', 'open' => '2027-05-01T12:56:00+00:00', 'close' => '2027-05-01T16:40:00+00:00',
                ],
                [
                    'dist_mi' => 124.3, 'dist_km' => 200.0, 'long' => -75.2, 'lat' => 40.7,
                    'name' => 'Finish', 'style' => 'staffed', 'address' => '1 Main St',
                    'timed' => 'yes', 'open' => '2027-05-01T15:53:00+00:00', 'close' => '2027-05-01T23:30:00+00:00',
                ],
            ],
            'event_timezone_name' => 'America/New_York',
            'route_url' => 'https://example.test/routes/1',
        ];
    }

    /**
     * get_event_data() puts control_ride_options from the route's controls into the
     * event data; this does the same for the fixture.
     *
     * @param list<array<string, mixed>> $route_controles
     * @param array<string, mixed> $extra
     * @return array<string, mixed>
     */
    private static function publishWithControls(array $route_controles, array $extra = []): array
    {
        $d = array_merge(self::eventData(), $extra);
        $d['control_ride_options'] = (new RideOptions())->control_options($route_controles);
        return (new EventLister())->published_edata($d);
    }

    /**
     * @param list<array<string, mixed>> $event_list
     */
    private static function sign(array $event_list): string
    {
        $club_acp_code = '938017';
        $nonce = 'n0nce';
        $minimum_app_version = (new EventLister())->minimum_app_version;
        $event_errors = [];
        $payload = compact('club_acp_code', 'nonce', 'minimum_app_version', 'event_list', 'event_errors');

        $method = new \ReflectionMethod(EventLister::class, 'sign_json');
        $method->setAccessible(true);
        return $method->invoke(new EventLister(), $payload, self::SECRET);
    }

    // ---------------------------------------------------------------- AC1

    // AC1 (intent 0004)
    public function testFromAttributesReadsOptionsFromParsedDescription(): void
    {
        $a = (new Rwgps())->parse_description('#name=Cafe #proximity_radius=800 #ignore_open_close_times=yes #style=merchant');
        $this->assertSame(['proximity_radius' => 800, 'ignore_open_close_times' => true], $this->opts->from_attributes($a));

        // non-option attributes are ignored
        $this->assertSame([], $this->opts->from_attributes(['name' => 'Cafe', 'style' => 'merchant', 'comment' => 'x']));
        $this->assertSame([], $this->opts->from_attributes([]));
    }

    // AC1 (intent 0004)
    public function testFlagSpellingsAreCaseInsensitiveAndTrimmed(): void
    {
        $true = ['yes', 'YES', ' Yes ', 'true', 'True', '1', ' 1'];
        $false = ['no', 'NO', ' No ', 'false', 'FALSE', '0', '0 '];
        foreach ($true as $v) {
            $this->assertSame(['ignore_open_close_times' => true], $this->opts->from_attributes(['ignore_open_close_times' => $v]), $v);
        }
        foreach ($false as $v) {
            // an explicit no is false, not absent
            $this->assertSame(['ignore_open_close_times' => false], $this->opts->from_attributes(['ignore_open_close_times' => $v]), $v);
        }
        $this->assertSame(['proximity_radius' => 800], $this->opts->from_attributes(['proximity_radius' => ' 800 ']));
    }

    // ---------------------------------------------------------------- AC2

    // AC2 (intent 0004)
    public function testInvalidValuesAreDroppedValidOnesKept(): void
    {
        foreach (['far', '0', '-5', '1.5', '', '00', '1e3', '9999999999'] as $bad) {
            $r = $this->opts->from_attributes(['proximity_radius' => $bad, 'ignore_open_close_times' => 'no']);
            $this->assertSame(['ignore_open_close_times' => false], $r, "radius '$bad'");
            $this->assertSame([], $this->opts->validate($r));
        }
        foreach (['maybe', '', '2', 'y'] as $bad) {
            $r = $this->opts->from_attributes(['ignore_open_close_times' => $bad, 'proximity_radius' => '800']);
            $this->assertSame(['proximity_radius' => 800], $r, "flag '$bad'");
            $this->assertSame([], $this->opts->validate($r));
        }
        // non-string values never throw
        $r = $this->opts->from_attributes(['proximity_radius' => ['x'], 'ignore_open_close_times' => null]);
        $this->assertSame([], $r);
        $this->assertSame([], $this->opts->from_attributes(null));
    }

    // ---------------------------------------------------------------- AC3

    // AC3 (intent 0004)
    public function testAttributeWarningsOnePerInvalidOption(): void
    {
        $w = $this->opts->attribute_warnings(
            ['name' => 'Cafe', 'proximity_radius' => 'far', 'ignore_open_close_times' => 'maybe'],
            2
        );
        $this->assertCount(2, $w);
        $this->assertStringContainsString('proximity_radius', $w[0]);
        $this->assertStringContainsString('controle 2', $w[0]);
        $this->assertStringContainsString('ignore_open_close_times', $w[1]);
        $this->assertStringContainsString('controle 2', $w[1]);

        $this->assertSame([], $this->opts->attribute_warnings(['proximity_radius' => '800', 'ignore_open_close_times' => 'no'], 1));
        $this->assertSame([], $this->opts->attribute_warnings(['name' => 'Cafe'], 1));
        $this->assertSame([], $this->opts->attribute_warnings([], 1));
    }

    // ---------------------------------------------------------------- AC4

    // AC4 (intent 0004)
    public function testOptionKeysAreValidControleKeys(): void
    {
        $keys = (new Rwgps())->valid_controle_keys;
        foreach (RideOptions::CONTROL_OPTIONS as $name) {
            $this->assertContains($name, $keys);
        }
        // start codes are for the whole ride, set for the event or region only
        $this->assertNotContains('start_codes_disabled', RideOptions::CONTROL_OPTIONS);
        $this->assertNotContains('start_codes_disabled', $keys);
        // the existing keys are all still there, in order
        $this->assertSame(
            ['name', 'address', 'phone', 'style', 'timed', 'question', 'tzname', 'photo', 'comment'],
            array_slice($keys, 0, 9)
        );
    }

    // AC4 (intent 0004)
    public function testExtractControlesWithOptionsWarnsOnlyForInvalidValues(): void
    {
        [$plain, $plainWarnings] = self::extract(self::START, self::MIDDLE, self::FINISH);
        $this->assertSame([], $plainWarnings);

        [$controles, $warnings] = self::extract(
            self::START,
            self::MIDDLE . ' #proximity_radius=800 #ignore_open_close_times=no',
            self::FINISH
        );
        $this->assertSame([], $warnings);
        foreach ($warnings as $w) {
            $this->assertStringNotContainsString('Unrecognized', $w);
        }
        // attributes come through parse_description unchanged
        $this->assertSame(
            ['name' => 'Cafe', 'address' => '2 Elm St', 'style' => 'merchant', 'proximity_radius' => '800',
                'ignore_open_close_times' => 'no'],
            $controles[1]['attributes']
        );

        [, $warnings] = self::extract(self::START, self::MIDDLE . ' #proximity_radius=far', self::FINISH . ' #ignore_open_close_times=maybe');
        $this->assertCount(2, $warnings);
        $this->assertStringContainsString("'proximity_radius' of controle 2", $warnings[0]);
        $this->assertStringContainsString("'ignore_open_close_times' of controle 3", $warnings[1]);
    }

    // Maintainer review on PR 12: start codes are not a control-level option
    public function testStartCodesDisabledOnAControlIsNotAnOption(): void
    {
        [$controles, $warnings] = self::extract(
            self::START,
            self::MIDDLE . ' #start_codes_disabled=yes #proximity_radius=800',
            self::FINISH
        );
        $this->assertSame(["Unrecognized attribute 'start_codes_disabled' for controle 2"], $warnings);
        $this->assertSame([1 => ['proximity_radius' => 800]], $this->opts->control_options($controles));
        $this->assertSame([], $this->opts->from_attributes(['start_codes_disabled' => 'yes']));
        $this->assertSame([], $this->opts->attribute_warnings(['start_codes_disabled' => 'maybe'], 2));

        // a control value never overrides the event's or region's start codes
        $this->assertSame(
            ['start_codes_disabled' => true],
            $this->opts->resolve(['start_codes_disabled' => true], [], ['start_codes_disabled' => false])
        );
        $p = self::publishWithControls($controles, ['event_ride_options' => ['start_codes_disabled' => true]]);
        $this->assertSame(['start_codes_disabled' => true], $p['ride_options']);
        $this->assertSame(['proximity_radius' => 800], $p['controls'][1]['ride_options']);
        $p = (new EventLister())->published_edata(
            array_merge(self::eventData(), ['control_ride_options' => [1 => ['start_codes_disabled' => true]]])
        );
        $this->assertArrayNotHasKey('ride_options', $p['controls'][1]);
    }

    // AC4 (intent 0004)
    public function testExistingControleWarningsUnchanged(): void
    {
        [, $warnings] = self::extract(self::START . ' #bogus=1', '#name=Cafe #style=weird', self::FINISH);
        $this->assertSame([
            "Unrecognized attribute 'bogus' for controle 1",
            'Controle 2 has no address  set.',
            "Controle 2 has unknown style 'weird'. Known styles are: staffed overnight merchant photo open info postcard",
        ], $warnings);

        // parse_description itself is unchanged, including with a valid list
        $rwgps = new Rwgps();
        $this->assertSame(
            ['name' => 'X', 'proximity_radius' => '800'],
            $rwgps->parse_description("#Name: X\n #PROXIMITY_RADIUS = 800")
        );
        $this->assertSame(
            ['pavement_type' => 'gravel', 'unrecognized' => ['#proximity_radius=800']],
            $rwgps->parse_description('#pavement_type=gravel #proximity_radius=800', $rwgps->valid_event_description_keys)
        );
    }

    // ---------------------------------------------------------------- AC5

    // AC5 (intent 0004)
    public function testRadiusOnControlTwoOfThreeIsPublishedOnEntryOneOnly(): void
    {
        [$controles] = self::extract(self::START, self::MIDDLE . ' #proximity_radius=800', self::FINISH);

        $this->assertSame([1 => ['proximity_radius' => 800]], $this->opts->control_options($controles));

        $p = self::publishWithControls($controles, ['event_ride_options' => ['ignore_open_close_times' => true]]);

        $this->assertSame(['proximity_radius' => 800], $p['controls'][1]['ride_options']);
        $this->assertArrayNotHasKey('ride_options', $p['controls'][0]);
        $this->assertArrayNotHasKey('ride_options', $p['controls'][2]);
        // event-level options are unaffected
        $this->assertSame(['ignore_open_close_times' => true], $p['ride_options']);

        // the index is the position in the list, as for $controls
        $this->assertSame(
            [1 => ['proximity_radius' => 5]],
            $this->opts->control_options([7 => ['attributes' => []], 'x' => ['attributes' => ['proximity_radius' => '5']], 9 => []])
        );
    }

    // ---------------------------------------------------------------- AC6

    // AC6 (intent 0004)
    public function testControlOptionsOverrideEventAndRegionAndExplicitNoIsFalse(): void
    {
        [$controles] = self::extract(
            self::START,
            self::MIDDLE . ' #proximity_radius=800 #ignore_open_close_times=no',
            self::FINISH
        );
        $control = $this->opts->control_options($controles)[1];

        $region = ['proximity_radius' => 100, 'start_codes_disabled' => true, 'ignore_open_close_times' => true];
        $event = ['proximity_radius' => 300, 'ignore_open_close_times' => true];
        $this->assertSame(
            ['proximity_radius' => 800, 'start_codes_disabled' => true, 'ignore_open_close_times' => false],
            $this->opts->resolve($region, $event, $control)
        );

        $p = self::publishWithControls($controles, ['region_ride_options' => $region, 'event_ride_options' => $event]);
        $this->assertSame(['proximity_radius' => 800, 'ignore_open_close_times' => false], $p['controls'][1]['ride_options']);
        $this->assertStringContainsString('"ignore_open_close_times":false', json_encode($p['controls'][1]));
    }

    // ---------------------------------------------------------------- AC7

    // AC7 (intent 0004)
    public function testNoControlOptionsPublishExactlyAsBefore(): void
    {
        // Fixed snapshot of published_edata() for the fixture before control options existed.
        $before = '{"event_id":"938017-42","name":"Hilly 200","distance":200,"gravel_distance":0,'
            . '"sanction":"acp","type":"brm","start_city":"Easton","start_state":"PA","cue_version":3,'
            . '"club_acp_code":"938017","checkin_post_url":"https:\/\/example.test\/post_checkin",'
            . '"event_info_url":"https:\/\/example.test\/event_info\/938017-42",'
            . '"checkin_status_url":"https:\/\/example.test\/checkin_status\/938017-42",'
            . '"organizer_name":"Ann Organizer","organizer_phone":"555-0100","start_time_window":null,'
            . '"controls":['
            . '{"dist_mi":0,"dist_km":0,"long":-75.2,"lat":40.7,"name":"Start","style":"staffed",'
            . '"address":"1 Main St","timed":"yes","open":"2027-05-01T10:00:00+00:00","close":"2027-05-01T11:00:00+00:00"},'
            . '{"dist_mi":62.1,"dist_km":100,"long":-75.5,"lat":40.9,"name":"Cafe","style":"merchant",'
            . '"address":"2 Elm St","timed":"yes","open":"2027-05-01T12:56:00+00:00","close":"2027-05-01T16:40:00+00:00"},'
            . '{"dist_mi":124.3,"dist_km":200,"long":-75.2,"lat":40.7,"name":"Finish","style":"staffed",'
            . '"address":"1 Main St","timed":"yes","open":"2027-05-01T15:53:00+00:00","close":"2027-05-01T23:30:00+00:00"}'
            . ']}';

        $this->assertSame($before, json_encode((new EventLister())->published_edata(self::eventData())));

        // controls with no option attributes
        [$controles] = self::extract(self::START, self::MIDDLE, self::FINISH);
        $this->assertSame([], $this->opts->control_options($controles));
        $this->assertSame($before, json_encode(self::publishWithControls($controles)));

        // a route with no controls at all
        $this->assertSame($before, json_encode(self::publishWithControls([])));

        // only invalid option values: nothing published either
        [$controles] = self::extract(self::START, self::MIDDLE . ' #proximity_radius=far', self::FINISH);
        $this->assertSame($before, json_encode(self::publishWithControls($controles)));
    }

    // AC7 (intent 0004)
    public function testChangingAControlOptionChangesTheSignature(): void
    {
        [$none] = self::extract(self::START, self::MIDDLE, self::FINISH);
        [$r800] = self::extract(self::START, self::MIDDLE . ' #proximity_radius=800', self::FINISH);
        [$r801] = self::extract(self::START, self::MIDDLE . ' #proximity_radius=801', self::FINISH);

        $base = self::sign([(new EventLister())->published_edata(self::eventData())]);
        $this->assertSame($base, self::sign([self::publishWithControls($none)]));

        $s800 = self::sign([self::publishWithControls($r800)]);
        $this->assertNotSame($base, $s800);
        $this->assertNotSame($s800, self::sign([self::publishWithControls($r801)]));
        $this->assertSame($s800, self::sign([self::publishWithControls($r800)]));
    }
}

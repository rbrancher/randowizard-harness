<?php

namespace Tests\Unit;

use App\Controllers\EventLister;
use App\Libraries\RideOptions;
use Tests\Support\AppTestCase;

/**
 * Ride options in the published event feed (EventProcessor::published_edata) and in
 * the signed future_events payload (EventLister::sign_json). Intent 0002, AC4-AC6.
 *
 * The controller is built without initController(), so no database or session is
 * touched: published_edata() only reshapes the array it is given, and sign_json()
 * (private) is called through reflection.
 */
final class RideOptionsFeedTest extends AppTestCase
{
    private const SECRET = 'harness-test-secret';

    /**
     * The fields get_event_data() returns that published_edata() reads, plus some it ignores.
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
                    'name' => 'Café', 'style' => 'merchant', 'address' => '2 Elm St',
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
     * @param array<string, mixed> $eventData
     * @return array<string, mixed>
     */
    private static function publish(array $eventData): array
    {
        return (new EventLister())->published_edata($eventData);
    }

    /**
     * Builds the payload exactly as EventLister::json_list_events() does and signs it.
     *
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
        $signature = $method->invoke(new EventLister(), $payload, self::SECRET);

        // and it is the documented algorithm
        $expected = base64_encode(hash_hmac(
            'sha256',
            json_encode($payload, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
            self::SECRET,
            true
        ));
        self::assertSame($expected, $signature);

        return $signature;
    }

    // AC4 (intent 0002)
    public function testEventOptionsAreRegionPlusEventOnEventObject(): void
    {
        $d = self::eventData();
        $d['region_ride_options'] = ['proximity_radius' => 500, 'start_codes_disabled' => true];
        $d['event_ride_options'] = ['start_codes_disabled' => false];

        $p = self::publish($d);

        $this->assertSame(['proximity_radius' => 500, 'start_codes_disabled' => false], $p['ebrevet_options']);
        foreach ($p['controls'] as $control) {
            $this->assertArrayNotHasKey('ebrevet_options', $control);
        }
    }

    // AC4 (intent 0002)
    public function testControlOptionsOnlyOnThatControlAndControlLevelOnly(): void
    {
        $d = self::eventData();
        $d['region_ride_options'] = ['ignore_open_close_times' => true];
        $d['control_ride_options'] = [1 => ['proximity_radius' => 50]];

        $p = self::publish($d);

        $this->assertSame(['ignore_open_close_times' => true], $p['ebrevet_options']);
        // control entry carries only the control-level options, not region/event ones
        $this->assertSame(['proximity_radius' => 50], $p['controls'][1]['ebrevet_options']);
        $this->assertArrayNotHasKey('ebrevet_options', $p['controls'][0]);
        $this->assertArrayNotHasKey('ebrevet_options', $p['controls'][2]);
        // the rest of the control entry is untouched
        $expected = self::eventData()['controls'][1];
        unset($p['controls'][1]['ebrevet_options']);
        $this->assertSame($expected, $p['controls'][1]);
    }

    // AC4 (intent 0002)
    public function testNothingSetMeansNoKeyAnywhere(): void
    {
        $d = self::eventData();
        $d['region_ride_options'] = [];
        $d['event_ride_options'] = ['proximity_radius' => null];
        $d['control_ride_options'] = [0 => [], 2 => ['bogus' => true]];

        $p = self::publish($d);

        $this->assertArrayNotHasKey('ebrevet_options', $p);
        foreach ($p['controls'] as $control) {
            $this->assertArrayNotHasKey('ebrevet_options', $control);
        }
    }

    /** "Café" as json_encode() writes it by default: Caf, backslash, u00e9. */
    private static function escapedCafe(): string
    {
        return '"Caf' . chr(92) . 'u00e9"';
    }

    // AC5 (intent 0002)
    public function testNoOptionsGivesTheSamePublishedEventAsBefore(): void
    {
        // Fixed snapshot of published_edata() output for the fixture before Ride options existed.
        $before = '{"event_id":"938017-42","name":"Hilly 200","distance":200,"gravel_distance":0,'
            . '"sanction":"acp","type":"brm","start_city":"Easton","start_state":"PA","cue_version":3,'
            . '"club_acp_code":"938017","checkin_post_url":"https:\/\/example.test\/post_checkin",'
            . '"event_info_url":"https:\/\/example.test\/event_info\/938017-42",'
            . '"checkin_status_url":"https:\/\/example.test\/checkin_status\/938017-42",'
            . '"organizer_name":"Ann Organizer","organizer_phone":"555-0100","start_time_window":null,'
            . '"controls":['
            . '{"dist_mi":0,"dist_km":0,"long":-75.2,"lat":40.7,"name":"Start","style":"staffed",'
            . '"address":"1 Main St","timed":"yes","open":"2027-05-01T10:00:00+00:00","close":"2027-05-01T11:00:00+00:00"},'
            . '{"dist_mi":62.1,"dist_km":100,"long":-75.5,"lat":40.9,"name":' . self::escapedCafe() . ',"style":"merchant",'
            . '"address":"2 Elm St","timed":"yes","open":"2027-05-01T12:56:00+00:00","close":"2027-05-01T16:40:00+00:00"},'
            . '{"dist_mi":124.3,"dist_km":200,"long":-75.2,"lat":40.7,"name":"Finish","style":"staffed",'
            . '"address":"1 Main St","timed":"yes","open":"2027-05-01T15:53:00+00:00","close":"2027-05-01T23:30:00+00:00"}'
            . ']}';

        $this->assertSame($before, json_encode(self::publish(self::eventData())));

        // empty option arrays at every level are the same as none at all
        $d = self::eventData();
        $d['region_ride_options'] = [];
        $d['event_ride_options'] = [];
        $d['control_ride_options'] = [];
        $this->assertSame($before, json_encode(self::publish($d)));
    }

    /**
     * The fixture as get_event_data() returns it with stored option columns: the joined
     * event row sits under 'event', as get_event_data() leaves it. Each option has its
     * own column on region and event; values are as the database returns them (strings,
     * NULL when not set).
     *
     * @param array<string, ?string> $region option name => region column value
     * @param array<string, ?string> $event option name => event column value
     * @return array<string, mixed>
     */
    private static function eventDataWithColumns(array $region, array $event): array
    {
        $d = self::eventData();
        $row = ['event_id' => 42, 'region_id' => 938017];
        foreach (array_keys(RideOptions::OPTIONS) as $name) {
            // event.*, region.* leaves the region's column under the bare name
            $row[$name] = $region[$name] ?? null;
            $row[RideOptions::REGION_PREFIX . $name] = $region[$name] ?? null;
            $row[RideOptions::EVENT_PREFIX . $name] = $event[$name] ?? null;
        }
        $d['event'] = $row;
        return $d;
    }

    // AC4 (intent 0003)
    public function testStoredRegionAndEventColumnsArePublished(): void
    {
        $p = self::publish(self::eventDataWithColumns(['proximity_radius' => '300'], ['start_codes_disabled' => '1']));

        $this->assertSame(['proximity_radius' => 300, 'start_codes_disabled' => true], $p['ebrevet_options']);
        foreach ($p['controls'] as $control) {
            $this->assertArrayNotHasKey('ebrevet_options', $control);
        }

        // event column overrides the region column, option by option; 0 is an explicit no
        $p = self::publish(self::eventDataWithColumns(
            ['proximity_radius' => '300', 'start_codes_disabled' => '1'],
            ['start_codes_disabled' => '0']
        ));
        $this->assertSame(['proximity_radius' => 300, 'start_codes_disabled' => false], $p['ebrevet_options']);

        // a bad column value is ignored, the other level still applies
        $p = self::publish(self::eventDataWithColumns(['proximity_radius' => '0'], ['ignore_open_close_times' => '1']));
        $this->assertSame(['ignore_open_close_times' => true], $p['ebrevet_options']);
    }

    // AC5 (intent 0003)
    public function testNullColumnsPublishExactlyAsBefore(): void
    {
        $before = json_encode(self::publish(self::eventData()));
        $this->assertSame($before, json_encode(self::publish(self::eventDataWithColumns([], []))));
        $blank = array_fill_keys(array_keys(RideOptions::OPTIONS), '');
        $this->assertSame($before, json_encode(self::publish(self::eventDataWithColumns($blank, $blank))));

        // and the before snapshot is the fixed one from intent 0002
        $this->testNoOptionsGivesTheSamePublishedEventAsBefore();

        // signature unchanged: same payload, same signature
        $this->assertSame(
            self::sign([self::publish(self::eventData())]),
            self::sign([self::publish(self::eventDataWithColumns([], []))])
        );
        // stored options are covered by the signature
        $this->assertNotSame(
            self::sign([self::publish(self::eventData())]),
            self::sign([self::publish(self::eventDataWithColumns(['proximity_radius' => '300'], []))])
        );
    }

    // AC6 (intent 0002)
    public function testPublishedOptionsAreCoveredBySignature(): void
    {
        $d = self::eventData();
        $d['event_ride_options'] = ['proximity_radius' => 100];
        $d['control_ride_options'] = [1 => ['ignore_open_close_times' => false]];
        $base = self::sign([self::publish($d)]);

        $changedEvent = $d;
        $changedEvent['event_ride_options'] = ['proximity_radius' => 101];
        $this->assertNotSame($base, self::sign([self::publish($changedEvent)]));

        $changedControl = $d;
        $changedControl['control_ride_options'] = [1 => ['ignore_open_close_times' => true]];
        $this->assertNotSame($base, self::sign([self::publish($changedControl)]));

        $removed = $d;
        unset($removed['event_ride_options']);
        $this->assertNotSame($base, self::sign([self::publish($removed)]));

        // same input, same signature
        $this->assertSame($base, self::sign([self::publish($d)]));
    }
}

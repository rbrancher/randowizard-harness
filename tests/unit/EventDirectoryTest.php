<?php

namespace Tests\Unit;

use App\Libraries\EventDirectory;
use App\Models\Event;
use Tests\Support\AppTestCase;

/**
 * Intent 0001: public list of all regional events, organized by club
 * (Libraries/EventDirectory.php). Fixture rows mimic Event::getAllEvents().
 */
final class EventDirectoryTest extends AppTestCase
{
    private static int $nextId = 1;

    private function row(array $overrides = []): array
    {
        return array_merge([
            'event_id' => self::$nextId++,
            'region_id' => '905001',
            'club_name' => 'Alpha Randonneurs',
            'name' => 'Brevet',
            'distance' => 200,
            'sanction' => 'acp',
            'status' => '',
            'start_datetime' => '2026-06-06 07:00:00',
            'timezone_name' => 'America/Los_Angeles',
            'event_timezone_name' => 'America/Los_Angeles',
        ], $overrides);
    }

    private function utc(string $s): \DateTimeImmutable
    {
        return new \DateTimeImmutable($s, new \DateTimeZone('UTC'));
    }

    private function codes(array $events): array
    {
        return array_map(static fn ($e) => $e['event_code'], $events);
    }

    // ---- AC1 -------------------------------------------------------------

    public static function boundaryProvider(): array
    {
        // Start 07:00 PDT = 14:00 UTC. Cutoff minutes from the existing table.
        return [
            '200 km' => [200, 800],
            '400 km' => [400, 1600],
            '600 km' => [600, 2400],
            '1000 km' => [1000, 4500],
        ];
    }

    /**
     * @dataProvider boundaryProvider
     */
    public function testClassifyAtBoundaries(int $distance, int $cutoffMinutes): void
    {
        // AC1 (intent 0001)
        $event = $this->row(['distance' => $distance]);
        $start = $this->utc('2026-06-06 14:00:00');
        $cutoff = $start->modify("+{$cutoffMinutes} minutes");

        $this->assertSame('upcoming', EventDirectory::classify($event, $start->modify('-1 second')));
        $this->assertSame('underway', EventDirectory::classify($event, $start));
        $this->assertSame('underway', EventDirectory::classify($event, $cutoff->modify('-1 second')));
        $this->assertSame('underway', EventDirectory::classify($event, $cutoff));
        $this->assertSame('completed', EventDirectory::classify($event, $cutoff->modify('+1 second')));
    }

    public function testClassifyUsesEventTimezone(): void
    {
        // AC1 (intent 0001): 07:00 in New York is three hours before 07:00 in Los Angeles.
        $now = $this->utc('2026-06-06 12:00:00');

        $this->assertSame('upcoming', EventDirectory::classify($this->row(), $now));
        $this->assertSame(
            'underway',
            EventDirectory::classify($this->row(['timezone_name' => 'America/New_York']), $now)
        );
    }

    /**
     * @dataProvider boundaryProvider
     */
    public function testClassifyAgreesWithModelCutoff(int $distance): void
    {
        // AC1 (intent 0001): same cutoff instant as Event::getCutoffDatetime (used with isUnderwayQ).
        $event = $this->row(['distance' => $distance]);
        $model = (new \ReflectionClass(Event::class))->newInstanceWithoutConstructor();

        $this->assertSame(
            $model->getCutoffDatetime($event)->getTimestamp(),
            EventDirectory::cutoffDatetime($event)->getTimestamp()
        );
    }

    // ---- AC2 -------------------------------------------------------------

    public function testHiddenEventsExcludedEverywhere(): void
    {
        // AC2 (intent 0001)
        $now = $this->utc('2026-06-01 00:00:00');
        $events = [
            $this->row(['status' => 'hidden', 'start_datetime' => '2026-07-01 07:00:00']),
            $this->row(['status' => 'hidden', 'start_datetime' => '2026-01-01 07:00:00']),
            $this->row(['status' => 'hidden', 'region_id' => '905002', 'club_name' => 'Hidden Only']),
            $visibleFuture = $this->row(['start_datetime' => '2026-07-02 07:00:00']),
            $visiblePast = $this->row(['start_datetime' => '2026-01-02 07:00:00']),
        ];

        $clubs = EventDirectory::byClub($events, $now);
        $this->assertCount(1, $clubs);
        $this->assertSame(1, $clubs[0]['upcoming_count']);
        $this->assertSame(1, $clubs[0]['completed_count']);
        $this->assertSame([EventDirectory::eventCode($visibleFuture)], $this->codes($clubs[0]['upcoming']));
        $this->assertSame([EventDirectory::eventCode($visiblePast)], $this->codes($clubs[0]['completed']));
        $this->assertSame([], $clubs[0]['underway']);

        $next = EventDirectory::nextUpcoming($events, $now, 5);
        $this->assertSame([EventDirectory::eventCode($visibleFuture)], $this->codes($next));
    }

    // ---- AC3 -------------------------------------------------------------

    public function testCanceledEventsListedButNotCountedOrPreviewed(): void
    {
        // AC3 (intent 0001)
        $now = $this->utc('2026-06-01 00:00:00');
        $canceledFuture = $this->row(['status' => 'canceled', 'start_datetime' => '2026-07-01 07:00:00']);
        $canceledPast = $this->row(['status' => 'canceled', 'start_datetime' => '2026-01-01 07:00:00']);
        $events = [$canceledFuture, $canceledPast];

        $clubs = EventDirectory::byClub($events, $now);
        $this->assertCount(1, $clubs, 'a club with only canceled events is still listed');
        $this->assertSame(0, $clubs[0]['upcoming_count']);
        $this->assertSame(0, $clubs[0]['completed_count']);
        $this->assertTrue($clubs[0]['upcoming'][0]['canceled']);
        $this->assertTrue($clubs[0]['completed'][0]['canceled']);
        $this->assertSame(EventDirectory::eventCode($canceledFuture), $clubs[0]['upcoming'][0]['event_code']);

        $this->assertSame([], EventDirectory::nextUpcoming($events, $now, 5));

        $ok = $this->row(['start_datetime' => '2026-07-02 07:00:00']);
        $clubs = EventDirectory::byClub([$canceledFuture, $ok], $now);
        $this->assertSame(1, $clubs[0]['upcoming_count']);
        $this->assertFalse($clubs[0]['upcoming'][1]['canceled']);
    }

    public function testCanceledMatchesStatusSet(): void
    {
        // AC3 (intent 0001): status is a SET column, as checked by Event::statusQ.
        $this->assertTrue(EventDirectory::isCanceled($this->row(['status' => 'suspended,canceled'])));
        $this->assertTrue(EventDirectory::isHidden($this->row(['status' => 'canceled,hidden'])));
        $this->assertFalse(EventDirectory::isCanceled($this->row(['status' => ''])));
    }

    // ---- AC4 -------------------------------------------------------------

    public function testClubRanking(): void
    {
        // AC4 (intent 0001)
        $now = $this->utc('2026-06-01 00:00:00');
        $future = '2026-07-01 07:00:00';
        $past = '2026-01-01 07:00:00';
        $club = fn ($code, $name, $start, $extra = []) =>
            $this->row(array_merge(['region_id' => $code, 'club_name' => $name, 'start_datetime' => $start], $extra));

        $events = [
            // Delta: 1 upcoming, 3 completed
            $club('4', 'Delta', $future), $club('4', 'Delta', $past), $club('4', 'Delta', $past), $club('4', 'Delta', $past),
            // Bravo: 2 upcoming, 0 completed
            $club('2', 'Bravo', $future), $club('2', 'Bravo', $future),
            // Charlie and Able: 1 upcoming, 1 completed -> tie broken by name
            $club('3', 'Charlie', $future), $club('3', 'Charlie', $past),
            $club('1', 'Able', $past), $club('1', 'Able', $future),
            // Echo: only hidden -> omitted
            $club('5', 'Echo', $future, ['status' => 'hidden']),
            // Foxtrot: only canceled -> listed last with zero counts
            $club('6', 'Foxtrot', $future, ['status' => 'canceled']),
        ];
        shuffle($events);

        $names = array_map(static fn ($c) => $c['club_name'], EventDirectory::byClub($events, $now));
        $this->assertSame(['Bravo', 'Delta', 'Able', 'Charlie', 'Foxtrot'], $names);
    }

    public function testNoEventsNoClubs(): void
    {
        // AC4 (intent 0001)
        $this->assertSame([], EventDirectory::byClub([], $this->utc('2026-06-01 00:00:00')));
    }

    // ---- AC5 -------------------------------------------------------------

    public function testOrderWithinClub(): void
    {
        // AC5 (intent 0001)
        $now = $this->utc('2026-06-06 16:00:00'); // 09:00 PDT
        $u2 = $this->row(['start_datetime' => '2026-08-01 07:00:00']);
        $u1 = $this->row(['start_datetime' => '2026-07-01 07:00:00']);
        $u3 = $this->row(['start_datetime' => '2026-09-01 07:00:00']);
        $w2 = $this->row(['start_datetime' => '2026-06-06 08:00:00']);
        $w1 = $this->row(['start_datetime' => '2026-06-06 06:00:00', 'distance' => 400]);
        $c1 = $this->row(['start_datetime' => '2026-03-01 07:00:00']);
        $c2 = $this->row(['start_datetime' => '2026-05-01 07:00:00']);
        $c0 = $this->row(['start_datetime' => '2025-10-01 07:00:00']);

        $clubs = EventDirectory::byClub([$u2, $c1, $w2, $u1, $c2, $u3, $w1, $c0], $now);
        $code = [EventDirectory::class, 'eventCode'];

        $this->assertSame(array_map($code, [$u1, $u2, $u3]), $this->codes($clubs[0]['upcoming']));
        $this->assertSame(array_map($code, [$w1, $w2]), $this->codes($clubs[0]['underway']));
        $this->assertSame(array_map($code, [$c2, $c1, $c0]), $this->codes($clubs[0]['completed']));
    }

    // ---- AC6 -------------------------------------------------------------

    public function testNextUpcomingOrdersByInstantAcrossTimezones(): void
    {
        // AC6 (intent 0001): 08:00 New York (12:00 UTC) is before 06:00 Los Angeles (13:00 UTC).
        $now = $this->utc('2026-06-01 00:00:00');
        $la = $this->row(['start_datetime' => '2026-07-01 06:00:00']);
        $ny = $this->row([
            'region_id' => '905002', 'club_name' => 'East',
            'start_datetime' => '2026-07-01 08:00:00', 'timezone_name' => 'America/New_York',
        ]);

        $next = EventDirectory::nextUpcoming([$la, $ny], $now, 5);
        $this->assertSame([EventDirectory::eventCode($ny), EventDirectory::eventCode($la)], $this->codes($next));
    }

    public function testNextUpcomingLimitAndFilters(): void
    {
        // AC6 (intent 0001)
        $now = $this->utc('2026-06-01 00:00:00');
        $events = [
            $this->row(['start_datetime' => '2026-01-01 07:00:00']),                       // completed
            $this->row(['start_datetime' => '2026-05-31 16:00:00']),                       // underway
            $this->row(['start_datetime' => '2026-06-02 07:00:00', 'status' => 'canceled']),
            $this->row(['start_datetime' => '2026-06-02 07:00:00', 'status' => 'hidden']),
        ];
        $expected = [];
        foreach (['2026-06-09', '2026-06-03', '2026-06-08', '2026-06-04', '2026-06-07', '2026-06-05', '2026-06-06'] as $d) {
            $events[] = $e = $this->row(['start_datetime' => "$d 07:00:00", 'region_id' => '90500' . substr($d, -1)]);
            $expected[$d] = EventDirectory::eventCode($e);
        }
        ksort($expected);

        $this->assertSame(array_slice(array_values($expected), 0, 5), $this->codes(EventDirectory::nextUpcoming($events, $now, 5)));
        $this->assertCount(7, EventDirectory::nextUpcoming($events, $now, 10), 'fewer if fewer exist');
        $this->assertSame([], EventDirectory::nextUpcoming(array_slice($events, 0, 4), $now, 5), 'empty if none');
        $this->assertSame([], EventDirectory::nextUpcoming([], $now, 5));
    }

    // ---- AC7 -------------------------------------------------------------

    public function testHomepageEntryFields(): void
    {
        // AC7 (intent 0001)
        $event = $this->row([
            'event_id' => 42, 'region_id' => '905106', 'club_name' => 'PA Randonneurs',
            'name' => 'Water Gap', 'distance' => 300, 'sanction' => 'rusa',
            'start_datetime' => '2026-07-04 05:00:00', 'timezone_name' => 'America/New_York',
        ]);

        $next = EventDirectory::nextUpcoming([$event], $this->utc('2026-06-01 00:00:00'), 5);

        $this->assertSame([[
            'club_name' => 'PA Randonneurs',
            'name' => 'Water Gap',
            'distance' => 300,
            'sanction' => 'rusa',
            'start_text' => 'Jul 4 @ 05:00 EDT',
            'event_code' => '905106-42',
        ]], $next);
    }

    public function testEventCodeMatchesModel(): void
    {
        // AC7 (intent 0001): the code links to event_info just like Event::getEventCode.
        $event = $this->row(['event_id' => 7, 'region_id' => '905106', 'id' => '905106']);
        $model = (new \ReflectionClass(Event::class))->newInstanceWithoutConstructor();

        $this->assertSame($model->getEventCode($event), EventDirectory::eventCode($event));
    }

    // ---- AC8 -------------------------------------------------------------

    public static function cutoffProvider(): array
    {
        // Minutes produced by the original Event::duration speed table.
        return [
            [100, 400], [200, 800], [300, 1200], [400, 1600], [600, 2400],
            [1000, 4500], [1200, 5400], [1300, 5850], [1400, 6570], [2000, 10890],
        ];
    }

    /**
     * @dataProvider cutoffProvider
     */
    public function testCutoffDurationUnchanged(int $distance, int $minutes): void
    {
        // AC8 (intent 0001)
        $this->assertSame($minutes, EventDirectory::cutoffDuration($distance)->i);

        $model = (new \ReflectionClass(Event::class))->newInstanceWithoutConstructor();
        $duration = new \ReflectionMethod(Event::class, 'duration');
        $duration->setAccessible(true);
        $this->assertSame($minutes, $duration->invoke($model, $distance)->i);
    }
}

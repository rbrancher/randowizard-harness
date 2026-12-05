<?php

namespace Tests\Unit;

use App\Libraries\Controletimes;
use App\Libraries\Units;
use Tests\Support\AppTestCase;

/**
 * Baseline for the ACP/RUSA control time rules (Libraries/Controletimes.php).
 * These pin current behaviour; a change here can invalidate riders' results.
 */
final class ControletimesTest extends AppTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        // Controletimes refers to `units::m_per_km` in lower case. Production code loads
        // Units first; on a case-sensitive file system autoloading `units` would fail.
        class_exists(Units::class);
    }

    private function event(array $overrides = []): array
    {
        return array_merge([
            'event_date' => '2026-05-02',
            'event_time' => '06:00',
            'event_tz' => new \DateTimeZone('America/New_York'),
            'event_distance' => 200,
            'event_gravel_distance' => 0,
            'event_sanction' => 'rusa',
        ], $overrides);
    }

    private function times(array $controls, array $event): array
    {
        (new Controletimes())->compute_open_close($controls, $event);

        return array_map(
            static fn ($c) => [$c['open']->format('Y-m-d H:i'), $c['close']->format('Y-m-d H:i')],
            $controls
        );
    }

    public function testStartControlOpensAtStartAndClosesOneHourLater(): void
    {
        $t = $this->times([['d' => 0]], $this->event());

        $this->assertSame(['2026-05-02 06:00', '2026-05-02 07:00'], $t[0]);
    }

    public function testIntermediateControlUsesSpeedTable(): void
    {
        // 100 km: open 60/34 + 40/34 = 2h56m; close 60/20+1 + 40/15 = 6h40m.
        $t = $this->times([['d' => 100_000]], $this->event());

        $this->assertSame(['2026-05-02 08:56', '2026-05-02 12:40'], $t[0]);
    }

    public function testFinishUsesOfficialDistanceAndStandardCutoff(): void
    {
        // Route measures 203.4 km, but the finish is timed on the official 200 km:
        // open 200/34 = 5h53m; close is the standard 13h30m for a 200.
        $t = $this->times([['d' => 203_400, 'finish' => true]], $this->event());

        $this->assertSame(['2026-05-02 11:53', '2026-05-02 19:30'], $t[0]);
    }

    public function testGravelAllowanceExtendsFinishClose(): void
    {
        // One minute per gravel km on the finish close only.
        $t = $this->times(
            [['d' => 200_000, 'finish' => true]],
            $this->event(['event_gravel_distance' => 45])
        );

        $this->assertSame(['2026-05-02 11:53', '2026-05-02 20:15'], $t[0]);
    }
}

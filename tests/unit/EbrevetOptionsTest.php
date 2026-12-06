<?php

namespace Tests\Unit;

use App\Libraries\EbrevetOptions;
use Tests\Support\AppTestCase;

/**
 * Resolving eBrevet options by control, event and region (Libraries/EbrevetOptions.php).
 * Intent 0002, AC1-AC3.
 */
final class EbrevetOptionsTest extends AppTestCase
{
    private EbrevetOptions $opts;

    protected function setUp(): void
    {
        parent::setUp();
        $this->opts = new EbrevetOptions();
    }

    // AC1 (intent 0002)
    public function testControlBeatsEventBeatsRegion(): void
    {
        $region = ['proximity_radius' => 500];
        $event = ['proximity_radius' => 300];
        $control = ['proximity_radius' => 100];

        $this->assertSame(['proximity_radius' => 100], $this->opts->resolve($region, $event, $control));
        $this->assertSame(['proximity_radius' => 300], $this->opts->resolve($region, $event, []));
        $this->assertSame(['proximity_radius' => 500], $this->opts->resolve($region, [], []));
    }

    // AC1 (intent 0002)
    public function testUnsetOptionsAreAbsentNotNullOrDefault(): void
    {
        $this->assertSame([], $this->opts->resolve([], [], []));
        $this->assertSame([], $this->opts->resolve());

        $r = $this->opts->resolve(['start_codes_disabled' => true], [], []);
        $this->assertSame(['start_codes_disabled' => true], $r);
        $this->assertArrayNotHasKey('proximity_radius', $r);
        $this->assertArrayNotHasKey('ignore_open_close_times', $r);

        // null means "not set" at that level, so the broader value shows through
        $this->assertSame(
            ['proximity_radius' => 250],
            $this->opts->resolve(['proximity_radius' => 250], ['proximity_radius' => null], [])
        );
    }

    // AC2 (intent 0002)
    public function testLevelsOverrideIndependentlyPerOption(): void
    {
        $region = ['ignore_open_close_times' => true];
        $event = ['start_codes_disabled' => true];
        $control = ['proximity_radius' => 75];

        $r = $this->opts->resolve($region, $event, $control);
        ksort($r);
        $this->assertSame([
            'ignore_open_close_times' => true,
            'proximity_radius' => 75,
            'start_codes_disabled' => true,
        ], $r);
    }

    // AC2 (intent 0002)
    public function testExplicitFalseOverridesBroaderTrue(): void
    {
        $region = ['ignore_open_close_times' => true, 'start_codes_disabled' => true];
        $event = ['start_codes_disabled' => false];
        $control = ['ignore_open_close_times' => false];

        $r = $this->opts->resolve($region, $event, $control);
        $this->assertSame(false, $r['ignore_open_close_times']);
        $this->assertSame(false, $r['start_codes_disabled']);

        $this->assertSame(['start_codes_disabled' => false],
            $this->opts->resolve(['start_codes_disabled' => true], ['start_codes_disabled' => false]));
    }

    // AC3 (intent 0002)
    public function testValidateAcceptsGoodOptions(): void
    {
        $this->assertSame([], $this->opts->validate([]));
        $this->assertSame([], $this->opts->validate([
            'proximity_radius' => 1,
            'ignore_open_close_times' => false,
            'start_codes_disabled' => true,
        ]));
    }

    // AC3 (intent 0002)
    public function testValidateReportsOneMessagePerProblem(): void
    {
        $errors = $this->opts->validate([
            'colour' => 'red',                    // unknown
            'proximity_radius' => 0,              // non-positive
            'ignore_open_close_times' => 'yes',   // non-boolean
            'start_codes_disabled' => 1,          // non-boolean
        ]);
        $this->assertCount(4, $errors);
        $this->assertStringContainsString('colour', $errors[0]);
        $this->assertStringContainsString('proximity_radius', $errors[1]);
        $this->assertStringContainsString('ignore_open_close_times', $errors[2]);
        $this->assertStringContainsString('start_codes_disabled', $errors[3]);
    }

    /**
     * @return array<string, array{mixed}>
     */
    public static function badRadii(): array
    {
        return [
            'zero' => [0],
            'negative' => [-5],
            'float' => [12.5],
            'whole float' => [100.0],
            'string' => ['100'],
            'bool' => [true],
        ];
    }

    // AC3 (intent 0002)
    #[\PHPUnit\Framework\Attributes\DataProvider('badRadii')]
    public function testBadRadiusRejectedAndNeverResolved(mixed $radius): void
    {
        $bad = ['proximity_radius' => $radius];
        $this->assertCount(1, $this->opts->validate($bad));

        $this->assertSame([], $this->opts->resolve($bad, $bad, $bad));
        // an invalid specific value does not hide a valid broader one
        $this->assertSame(['proximity_radius' => 200], $this->opts->resolve(['proximity_radius' => 200], $bad, $bad));
    }

    // AC3 (intent 0002)
    public function testBadFlagsAndUnknownNamesNeverResolved(): void
    {
        $bad = [
            'ignore_open_close_times' => 'true',
            'start_codes_disabled' => 0,
            'not_an_option' => true,
        ];
        $this->assertCount(3, $this->opts->validate($bad));
        $this->assertSame([], $this->opts->resolve($bad, $bad, $bad));

        $mixed = ['proximity_radius' => 50, 'not_an_option' => true, 'start_codes_disabled' => 'no'];
        $this->assertSame(['proximity_radius' => 50], $this->opts->resolve([], [], $mixed));
    }

    // AC3 (intent 0002)
    public function testValidateRejectsNonArray(): void
    {
        $this->assertCount(1, $this->opts->validate('proximity_radius=50'));
    }
}

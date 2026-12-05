<?php

namespace Tests\Unit;

use App\Libraries\Crypto;
use Tests\Support\AppTestCase;

/**
 * Start, check-in and finish codes (Libraries/Crypto.php).
 *
 * eBrevet computes the same codes on the phone (lib/signature.dart in ctnadovich/ebrevet),
 * so the algorithm here is a wire contract: changing it breaks every rider's app.
 * The expected values are derived independently in each test from the documented recipe.
 */
final class CryptoTest extends AppTestCase
{
    private const SECRET = 'harness-test-secret';

    private static function xy(string $hex): string
    {
        return str_replace(['0', '1'], ['X', 'Y'], strtoupper(substr($hex, 0, 4)));
    }

    public function testStartCodeRecipe(): void
    {
        $d = ['cue_version' => 3, 'event_code' => '938017-1234'];
        $expected = self::xy(hash('sha256', '3-938017-1234-42-' . self::SECRET));

        $code = (new Crypto())->make_start_code($d, 42, self::SECRET);

        $this->assertSame($expected, $code);
        $this->assertMatchesRegularExpression('/^[2-9A-FXY]{4}$/', $code);
    }

    public function testFinishCodeRecipe(): void
    {
        $d = ['elapsed_hhmm' => '12:34', 'global_event_id' => '938017-1234', 'rider_id' => 42];
        $expected = self::xy(hash('sha256', 'Finished:12:34-938017-1234-42-' . self::SECRET));

        $this->assertSame($expected, (new Crypto())->make_finish_code($d, self::SECRET));
    }

    public function testCheckinCodeIsAdjectiveNounFromWordLists(): void
    {
        $crypto = new Crypto();
        $d = ['control_index' => 2, 'event_code' => '938017-1234', 'rider_id' => 42];

        $hash = hash('sha256', '2-938017-1234-42-' . self::SECRET);
        $n = hexdec(substr($hash, 0, 8));
        $nouns = count($crypto->nouns);
        $expected = $crypto->adjectives[intdiv($n, $nouns) % count($crypto->adjectives)]
            . ' ' . $crypto->nouns[$n % $nouns];

        $this->assertSame($expected, $crypto->make_checkin_code($d, self::SECRET));
    }

    public function testCodesDependOnSecret(): void
    {
        $d = ['cue_version' => 1, 'event_code' => 'E'];
        $crypto = new Crypto();

        $this->assertNotSame(
            $crypto->make_start_code($d, 1, 'a'),
            $crypto->make_start_code($d, 1, 'b-differs-enough-to-change-hash')
        );
    }
}

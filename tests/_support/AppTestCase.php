<?php

namespace Tests\Support;

use CodeIgniter\Test\CIUnitTestCase;

/**
 * Base class for harness tests of the fork's code.
 *
 * Tests must never touch the network or a real database. There is no schema in the
 * fork yet, so database-backed code is out of reach until the harness grows one.
 */
abstract class AppTestCase extends CIUnitTestCase
{
}

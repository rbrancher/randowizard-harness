<?php

namespace Config;

/**
 * Harness override of app/Config/Paths.php (appstarter layout).
 * The framework package's own copy points at ../../system, which only works inside the
 * framework repo; here the framework lives under vendor/.
 */
class Paths
{
    public string $systemDirectory = __DIR__ . '/../../vendor/codeigniter4/framework/system';
    public string $appDirectory = __DIR__ . '/..';
    public string $writableDirectory = __DIR__ . '/../../writable';
    public string $testsDirectory = __DIR__ . '/../../tests';
    public string $viewDirectory = __DIR__ . '/../Views';
}

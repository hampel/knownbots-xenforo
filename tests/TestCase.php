<?php namespace Tests;

use Hampel\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    /**
     * Set $rootDir to '../../../..' if you use a vendor in your addon id (ie <Vendor/AddonId>)
     * Otherwise, set this to '../../..' for no vendor
     *
     * No trailing slash!
     */
    protected $rootDir = '../../../..';

    /**
     * @var array<string> $addonsToLoad an array of XenForo addon ids to load
     *
     * Load only this add-on. Without this, booting the app registers every active add-on
     * that declares composer_autoload onto XF's class loader, and a sibling's vendor tree
     * can supply PHPUnit itself - which kills the run before the first test.
     */
    protected $addonsToLoad = ['Hampel/KnownBots'];

    /**
     * A file the test needs, failing the test rather than carrying on with false.
     */
    protected function readFile(string $path) : string
    {
        $contents = file_get_contents($path);
        if ($contents === false)
        {
            $this->fail("could not read {$path}");
        }

        return $contents;
    }
}

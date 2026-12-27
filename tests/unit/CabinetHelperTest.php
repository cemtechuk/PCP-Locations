<?php

use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class CabinetHelperTest extends CIUnitTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        helper('cabinet');
    }

    public function testBuildsNamedPath(): void
    {
        $this->assertSame('/cabinet/CL/HACKNEY/P1', cabinet_path(['id' => 5, 'db' => 'CL', 'exchange' => 'HACKNEY', 'cab' => 'P1']));
        $this->assertSame('/cabinet/EA/SAFFRON+WALDEN/P149.1', cabinet_path(['id' => 5, 'db' => 'EA', 'exchange' => 'SAFFRON WALDEN', 'cab' => 'P149.1']));
    }

    public function testFallsBackToIdForUnroutableNames(): void
    {
        $this->assertSame('/cabinet/5', cabinet_path(['id' => 5, 'db' => 'CL', 'exchange' => 'HACKNEY', 'cab' => 'P1/2']));
    }
}

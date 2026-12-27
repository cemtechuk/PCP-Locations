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
        $this->assertSame('/cl/hackney/p1', cabinet_path(['id' => 5, 'db' => 'CL', 'exchange' => 'HACKNEY', 'cab' => 'P1']));
        $this->assertSame('/ea/saffron+walden/p149.1', cabinet_path(['id' => 5, 'db' => 'EA', 'exchange' => 'SAFFRON WALDEN', 'cab' => 'P149.1']));
    }

    public function testExchangeBuildingIsNotUnderCabinet(): void
    {
        $this->assertSame('/sm/stotfold', exchange_path('SM', 'STOTFOLD'));
        $this->assertSame('/sm/stotfold/exch', cabinet_path(['id' => 5, 'db' => 'SM', 'exchange' => 'STOTFOLD', 'cab' => 'EXCH']));
    }

    public function testFallsBackToIdForUnroutableNames(): void
    {
        $this->assertSame('/cabinet/5', cabinet_path(['id' => 5, 'db' => 'CL', 'exchange' => 'HACKNEY', 'cab' => 'P1/2']));
    }
}

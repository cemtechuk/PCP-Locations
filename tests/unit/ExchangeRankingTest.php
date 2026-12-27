<?php

use App\Models\CabinetModel;
use CodeIgniter\Test\CIUnitTestCase;

/**
 * @internal
 */
final class ExchangeRankingTest extends CIUnitTestCase
{
    private function rank(array $names, string $query): array
    {
        $rows = array_map(static fn($n) => ['exchange' => $n], $names);

        return array_column(CabinetModel::rankByExchange($rows, $query), 'exchange');
    }

    public function testExactNameBeatsSubstring(): void
    {
        $this->assertSame(['WARE', 'EDGWARE'], $this->rank(['EDGWARE', 'WARE'], 'ware'));
    }

    public function testRanksExactThenPrefixThenWordThenSubstring(): void
    {
        $this->assertSame(
            ['WARE', 'WAREHAM', 'GREAT WARE', 'EDGWARE'],
            $this->rank(['EDGWARE', 'GREAT WARE', 'WARE', 'WAREHAM'], ' Ware ')
        );
    }

    public function testKeepsOrderForTiesAndEmptyQuery(): void
    {
        $this->assertSame(['HACKNEY A', 'HACKNEY B'], $this->rank(['HACKNEY A', 'HACKNEY B'], 'hack'));
        $this->assertSame(['EDGWARE', 'WARE'], $this->rank(['EDGWARE', 'WARE'], ''));
    }
}

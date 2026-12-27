<?php

namespace App\Models;

use CodeIgniter\Model;

class CabinetModel extends Model
{
    protected $table         = 'cabinets';
    protected $primaryKey    = 'id';
    protected $allowedFields = ['db', 'db_name', 'exchange', 'cab', 'address', 'lat', 'lng', 'notes'];

    /**
     * Live exchange search — returns exchanges matching the query.
     * Pulls the EXCH row's coordinates via conditional aggregation so the
     * Maps link points to the exchange building, not a cabinet.
     * Best name match first (see rankByExchange).
     */
    public function searchExchanges(string $query): array
    {
        $builder = $this->db->table('cabinets');

        if ($query !== '') {
            $builder->like('exchange', $query);
        }

        $rows = $builder
            ->select("db, db_name, exchange,
                      COUNT(*) AS cabinet_count,
                      MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lat END) AS exch_lat,
                      MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lng END) AS exch_lng")
            ->groupBy('db, db_name, exchange')
            ->orderBy('exchange', 'ASC')
            ->get()
            ->getResultArray();

        return self::rankByExchange($rows, $query);
    }

    /**
     * Order rows by how well their exchange name matches the query: exact,
     * then starts with it, then a later word starts with it, then any other
     * substring. Keeps "ware" from returning EDGWARE ahead of WARE.
     * Rows of equal rank keep their existing order.
     */
    public static function rankByExchange(array $rows, string $query): array
    {
        $query = strtoupper(trim($query));

        if ($query === '') {
            return $rows;
        }

        $rank = static function (array $row) use ($query): int {
            $name = strtoupper($row['exchange']);

            return match (true) {
                $name === $query                  => 0,
                str_starts_with($name, $query)    => 1,
                str_contains($name, ' ' . $query) => 2,
                default                           => 3,
            };
        };

        usort($rows, static fn($a, $b) => $rank($a) <=> $rank($b));

        return $rows;
    }

    /**
     * All cabinets for a given exchange, with optional cabinet/address filter.
     */
    public function getCabinetsForExchange(string $db, string $exchange, string $filter = ''): array
    {
        $builder = $this->db->table('cabinets')
            ->where('db', $db)
            ->where('exchange', $exchange);

        if ($filter !== '') {
            $builder->groupStart()
                ->like('cab', $filter)
                ->orLike('address', $filter)
                ->groupEnd();
        }

        return $builder
            ->orderBy("LEFT(cab, 1) ASC, CAST(SUBSTRING(cab, 2) AS UNSIGNED) ASC", '', false)
            ->get()
            ->getResultArray();
    }

    /**
     * Summary info for a single exchange, including EXCH building coordinates.
     */
    public function getExchangeInfo(string $db, string $exchange): array|null
    {
        $row = $this->db->table('cabinets')
            ->select("db, db_name, exchange,
                      COUNT(*) AS cabinet_count,
                      MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lat END) AS exch_lat,
                      MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lng END) AS exch_lng")
            ->where('db', $db)
            ->where('exchange', $exchange)
            ->groupBy('db, db_name, exchange')
            ->get()
            ->getRowArray();

        return $row ?: null;
    }

    /**
     * Returns the 3 nearest exchanges to the given coordinates,
     * using the Haversine formula against each exchange's EXCH row.
     */
    public function getNearbyExchanges(float $lat, float $lng, int $limit = 3): array
    {
        $sql = "
            SELECT db, db_name, exchange, cabinet_count, exch_lat, exch_lng,
                   ROUND(
                       6371 * ACOS(LEAST(1.0,
                           COS(RADIANS(?)) * COS(RADIANS(exch_lat)) *
                           COS(RADIANS(exch_lng) - RADIANS(?)) +
                           SIN(RADIANS(?)) * SIN(RADIANS(exch_lat))
                       )), 2
                   ) AS distance_km
            FROM (
                SELECT db, db_name, exchange,
                       COUNT(*) AS cabinet_count,
                       MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lat END) AS exch_lat,
                       MAX(CASE WHEN UPPER(cab) = 'EXCH' THEN lng END) AS exch_lng
                FROM cabinets
                GROUP BY db, db_name, exchange
            ) AS exc
            WHERE exch_lat IS NOT NULL
            ORDER BY distance_km ASC
            LIMIT ?
        ";

        return $this->db->query($sql, [$lat, $lng, $lat, $limit])->getResultArray();
    }

    public function getRegions(): array
    {
        return $this->db->table('cabinets')
            ->select('db, db_name')
            ->distinct()
            ->orderBy('db_name', 'ASC')
            ->get()
            ->getResultArray();
    }

    public function exchangeExists(string $db, string $exchange): bool
    {
        return $this->db->table('cabinets')
            ->where('db', $db)
            ->where('exchange', $exchange)
            ->countAllResults() > 0;
    }

    /**
     * One cabinet by its natural key. Lowest id wins if duplicates exist.
     */
    public function findByName(string $db, string $exchange, string $cab): ?array
    {
        return $this->db->table('cabinets')
            ->where('db', strtoupper($db))
            ->where('exchange', strtoupper($exchange))
            ->where('cab', strtoupper($cab))
            ->orderBy('id', 'ASC')
            ->limit(1)
            ->get()
            ->getRowArray();
    }

    public function getTotalCount(): int
    {
        return $this->countAll();
    }

    public function getTotalExchanges(): int
    {
        return (int) $this->db
            ->query('SELECT COUNT(DISTINCT CONCAT(db, "|", exchange)) AS n FROM cabinets')
            ->getRow()->n;
    }

    public function getTotalRegions(): int
    {
        return (int) $this->db
            ->query('SELECT COUNT(DISTINCT db) AS n FROM cabinets')
            ->getRow()->n;
    }

    public function getTopExchanges(int $limit = 5): array
    {
        return $this->db->table('cabinets')
            ->select('db, db_name, exchange, COUNT(*) as cabinet_count')
            ->groupBy('db, db_name, exchange')
            ->orderBy('cabinet_count', 'DESC')
            ->limit($limit)
            ->get()
            ->getResultArray();
    }

    /**
     * Flat cabinet search by exchange name and exact cabinet number.
     * Allows callers to find a specific cabinet without knowing the db/region.
     *
     * If an exchange has exactly the given name, only that name is searched, so
     * a cabinet missing from WARE is not answered with EDGWARE's. Otherwise the
     * name is a partial match, best match first.
     */
    public function searchCabinet(string $exchange, string $cab): array
    {
        $exact = $this->db->table('cabinets')
            ->where('exchange', strtoupper($exchange))
            ->countAllResults() > 0;

        $builder = $this->db->table('cabinets');

        if ($exact) {
            $builder->where('exchange', strtoupper($exchange));
        } else {
            $builder->like('exchange', $exchange);
        }

        $rows = $builder
            ->where('UPPER(cab)', strtoupper($cab))
            ->orderBy('exchange', 'ASC')
            ->get()
            ->getResultArray();

        return self::rankByExchange($rows, $exchange);
    }
}

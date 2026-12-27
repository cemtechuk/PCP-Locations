<?php

namespace App\Controllers;

use App\Models\CabinetModel;

class Home extends BaseController
{
    protected CabinetModel $model;
    protected \CodeIgniter\Database\BaseConnection $db;

    public function __construct()
    {
        $this->model = new CabinetModel();
        $this->db    = \Config\Database::connect();
    }

    // ---------------------------------------------------------------
    // Home — exchange search page
    // ---------------------------------------------------------------
    public function index(): string
    {
        return view('home', [
            'title'           => 'PCP Locations — Exchange Search',
            'totalCount'      => $this->model->getTotalCount(),
            'rateLimitMinutes' => $this->getRateLimitMinutesRemaining(),
        ]);
    }

    // Returns the minutes remaining in the rate-limit window for the
    // current viewer/guest session, or null if not rate-limited.
    private function getRateLimitMinutesRemaining(): ?int
    {
        $role = session()->get('role');

        if ($role === 'viewer') {
            $limit      = max(1, (int) setting('viewer_rate_limit', '100'));
            $cachePrefix = 'rl_viewer_';
        } elseif ($role === 'guest') {
            $limit      = max(1, (int) setting('guest_rate_limit', '20'));
            $cachePrefix = 'rl_guest_';
        } else {
            return null;
        }

        $data = \Config\Services::cache()->get($cachePrefix . (int) session()->get('user_id'));

        if ($data && (int) $data['count'] >= $limit) {
            return (int) ceil(max(1, $data['reset_at'] - time()) / 60);
        }

        return null;
    }

    // ---------------------------------------------------------------
    // AJAX — nearest exchanges by GPS coordinates
    // ---------------------------------------------------------------
    public function nearbyExchanges(): \CodeIgniter\HTTP\ResponseInterface
    {
        $lat = (float) $this->request->getGet('lat');
        $lng = (float) $this->request->getGet('lng');

        if (! $lat || ! $lng) {
            return $this->response->setJSON([]);
        }

        $results = $this->model->getNearbyExchanges($lat, $lng, 3);

        $data = array_map(function (array $row): array {
            return [
                'exchange'      => $row['exchange'],
                'db_name'       => $row['db_name'],
                'db'            => $row['db'],
                'cabinet_count' => (int) $row['cabinet_count'],
                'distance_km'   => (float) $row['distance_km'],
                'detail_url'    => '/exchange/' . urlencode($row['db']) . '/' . urlencode($row['exchange']),
            ];
        }, $results);

        return $this->response->setJSON($data);
    }

    // ---------------------------------------------------------------
    // AJAX — live exchange search, returns JSON
    // ---------------------------------------------------------------
    public function exchangeSearch(): \CodeIgniter\HTTP\ResponseInterface
    {
        $query   = trim($this->request->getGet('q') ?? '');
        $results = $this->model->searchExchanges($query);

        $data = array_map(function (array $row): array {
            // Use the EXCH row coordinates if available, otherwise fall back to a name search
            if ($row['exch_lat'] && $row['exch_lng']) {
                $mapsUrl = 'https://www.google.com/maps?q=' . $row['exch_lat'] . ',' . $row['exch_lng'];
            } else {
                $mapsUrl = 'https://www.google.com/maps/search/' . urlencode($row['exchange'] . ' telephone exchange London');
            }

            return [
                'db'            => $row['db'],
                'db_name'       => $row['db_name'],
                'exchange'      => $row['exchange'],
                'cabinet_count' => (int) $row['cabinet_count'],
                'maps_url'      => $mapsUrl,
                'detail_url'    => '/exchange/' . urlencode($row['db']) . '/' . urlencode($row['exchange']),
            ];
        }, $results);

        return $this->response->setJSON($data);
    }

    // ---------------------------------------------------------------
    // Exchange detail — all cabinets for one exchange
    // ---------------------------------------------------------------
    public function exchangeDetail(string $db, string $exchange): string
    {
        $db       = urldecode($db);
        $exchange = urldecode($exchange);
        $filter   = trim($this->request->getGet('q') ?? '');

        $info     = $this->model->getExchangeInfo($db, $exchange);

        if (! $info) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Exchange not found.');
        }

        $cabinets = $this->model->getCabinetsForExchange($db, $exchange, $filter);

        return view('exchange_detail', [
            'title'      => $info['exchange'] . ' — PCP Locations',
            'info'       => $info,
            'cabinets'   => $cabinets,
            'filter'     => $filter,
            'totalCount' => $this->model->getTotalCount(),
        ]);
    }

    // ---------------------------------------------------------------
    // Cabinet detail — GET /cabinet/:db/:exchange/:cab
    // ---------------------------------------------------------------
    public function cabinetByName(string $db, string $exchange, string $cab): string
    {
        $cabinet = $this->model->findByName(urldecode($db), urldecode($exchange), urldecode($cab));

        if (! $cabinet) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Cabinet not found.');
        }

        return $this->renderCabinet($cabinet);
    }

    // ---------------------------------------------------------------
    // Old numeric links — GET /cabinet/:id
    // ---------------------------------------------------------------
    public function cabinet(int $id): string|\CodeIgniter\HTTP\RedirectResponse
    {
        $cabinet = $this->model->find($id);

        if (! $cabinet) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Cabinet not found.');
        }

        $path  = cabinet_path($cabinet);
        $named = $this->model->findByName($cabinet['db'], $cabinet['exchange'], $cabinet['cab']);

        // Render in place when the named URL can't lead back to this exact row
        // (unroutable characters, or a duplicate of another cabinet).
        if ($path === '/cabinet/' . $id || (int) ($named['id'] ?? 0) !== $id) {
            return $this->renderCabinet($cabinet);
        }

        return redirect()->to($path);
    }

    private function renderCabinet(array $cabinet): string
    {
        return view('cabinet_detail', [
            'title'      => $cabinet['exchange'] . ' ' . $cabinet['cab'] . ' — PCP Locations',
            'cabinet'    => $cabinet,
            'totalCount' => $this->model->getTotalCount(),
        ]);
    }

    // ---------------------------------------------------------------
    // CSV export — all cabinets for one exchange
    // GET /exchange/:db/:exchange/export
    // ---------------------------------------------------------------
    public function exportExchange(string $db, string $exchange): \CodeIgniter\HTTP\ResponseInterface
    {
        $db       = urldecode($db);
        $exchange = urldecode($exchange);
        $filter   = trim($this->request->getGet('q') ?? '');

        $info = $this->model->getExchangeInfo($db, $exchange);

        if (! $info) {
            throw \CodeIgniter\Exceptions\PageNotFoundException::forPageNotFound('Exchange not found.');
        }

        $cabinets = $this->model->getCabinetsForExchange($db, $exchange, $filter);

        return $this->buildCsvResponse($cabinets, strtolower("{$exchange}_cabinets"));
    }

    // ---------------------------------------------------------------
    // CSV export — all cabinets (admin only, called from dashboard)
    // GET /dashboard/export
    // ---------------------------------------------------------------
    public function exportAll(): \CodeIgniter\HTTP\ResponseInterface
    {
        $cabinets = $this->db->table('cabinets')
            ->orderBy('db')->orderBy('exchange')->orderBy('cab')
            ->get()->getResultArray();

        return $this->buildCsvResponse($cabinets, 'all_cabinets');
    }

    private function buildCsvResponse(array $cabinets, string $filename): \CodeIgniter\HTTP\ResponseInterface
    {
        $output = fopen('php://temp', 'r+');
        fputcsv($output, ['db', 'db_name', 'exchange', 'cab', 'address', 'lat', 'lng', 'notes']);

        foreach ($cabinets as $c) {
            fputcsv($output, [
                $c['db'], $c['db_name'], $c['exchange'], $c['cab'],
                $c['address'], $c['lat'], $c['lng'], $c['notes'],
            ]);
        }

        rewind($output);
        $csv = stream_get_contents($output);
        fclose($output);

        return $this->response
            ->setHeader('Content-Type', 'text/csv')
            ->setHeader('Content-Disposition', 'attachment; filename="' . $filename . '_' . date('Ymd') . '.csv"')
            ->setBody($csv);
    }
}

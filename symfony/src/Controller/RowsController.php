<?php

declare(strict_types=1);

namespace App\Controller;

use Doctrine\DBAL\Connection;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Attribute\Route;

final class RowsController extends AbstractController
{
    public function __construct(private readonly Connection $connection) {}

    #[Route('/api/rows', methods: ['GET'])]
    public function index(Request $request): JsonResponse
    {
        $team      = $request->query->get('team') ?: null;
        $search    = trim((string) $request->query->get('search', ''));
        $dateCol   = trim((string) $request->query->get('date_col', ''));
        $dateFrom  = trim((string) $request->query->get('date_from', ''));
        $dateTo    = trim((string) $request->query->get('date_to', ''));
        $sortParam = trim((string) $request->query->get('sort', ''));
        $offset    = max(0, (int) $request->query->get('offset', 0));
        $limit     = max(1, min(200, (int) $request->query->get('limit', 50)));

        $params = [];
        $where  = ["f.status = 'active'"];

        if ($team !== null) {
            $where[]        = 'f.project = :team';
            $params['team'] = $team;
        }

        if ($search !== '') {
            // Data is stored as unescaped UTF-8 JSON, so r.data::text contains real Cyrillic.
            // translate() maps Cyrillic upper→lower since lower() doesn't work in C locale.
            $cyrUp  = 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ';
            $cyrLo  = 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя';
            $where[] = "(lower(translate(r.data::text, '{$cyrUp}', '{$cyrLo}')) LIKE :search"
                . " OR lower(translate(f.name,    '{$cyrUp}', '{$cyrLo}')) LIKE :search_name"
                . " OR lower(translate(f.project, '{$cyrUp}', '{$cyrLo}')) LIKE :search_proj)";
            $searchLower           = '%' . mb_strtolower($search, 'UTF-8') . '%';
            $params['search']      = $searchLower;
            $params['search_name'] = $searchLower;
            $params['search_proj'] = $searchLower;
        }

        if ($dateCol !== '' && ($dateFrom !== '' || $dateTo !== '')) {
            $params['date_col'] = $dateCol;
            if ($dateFrom !== '') {
                $where[]             = '(r.data ->> :date_col) >= :date_from';
                $params['date_from'] = $dateFrom;
            }
            if ($dateTo !== '') {
                $where[]            = '(r.data ->> :date_col) <= :date_to';
                $params['date_to']  = $dateTo;
            }
        }

        $filtersRaw = $request->query->get('filters', '[]');
        $filters    = is_string($filtersRaw) ? (json_decode($filtersRaw, true) ?: []) : [];
        $cyrUp      = 'АБВГДЕЁЖЗИЙКЛМНОПРСТУФХЦЧШЩЪЫЬЭЮЯ';
        $cyrLo      = 'абвгдеёжзийклмнопрстуфхцчшщъыьэюя';
        foreach ($filters as $i => $f) {
            $col = trim((string) ($f['col'] ?? ''));
            if ($col === '' || !preg_match('/^[\w\s\-\/\(\).,а-яёА-ЯЁ]+$/u', $col)) continue;
            $escapedCol = str_replace("'", "''", $col);

            if (isset($f['min']) || isset($f['max'])) {
                // Numeric range filter
                $min = $f['min'] !== '' ? $f['min'] : null;
                $max = $f['max'] !== '' ? $f['max'] : null;
                if ($min !== null) {
                    $where[]            = "(r.data ->> '{$escapedCol}')::numeric >= :fn_min_{$i}";
                    $params["fn_min_{$i}"] = (float) $min;
                }
                if ($max !== null) {
                    $where[]            = "(r.data ->> '{$escapedCol}')::numeric <= :fn_max_{$i}";
                    $params["fn_max_{$i}"] = (float) $max;
                }
            } else {
                $val = trim((string) ($f['val'] ?? ''));
                if ($val === '') continue;
                $where[]      = "lower(translate(r.data ->> '{$escapedCol}', '{$cyrUp}', '{$cyrLo}')) LIKE :fv{$i}";
                $params["fv{$i}"] = '%' . mb_strtolower($val, 'UTF-8') . '%';
            }
        }

        $whereSql = implode(' AND ', $where);

        // Build ORDER BY from sort param: "col1:desc,col2:asc"
        $metaCols   = ['_file' => 'f.name', '_project' => 'f.project'];
        $orderParts = [];
        if ($sortParam !== '') {
            foreach (explode(',', $sortParam) as $part) {
                [$col, $dir] = array_pad(explode(':', $part, 2), 2, 'desc');
                $col = trim($col);
                $dir = strtoupper(trim($dir)) === 'ASC' ? 'ASC' : 'DESC';
                if (isset($metaCols[$col])) {
                    $orderParts[] = "{$metaCols[$col]} {$dir} NULLS LAST";
                } elseif ($col !== '' && preg_match('/^[\w\s\-\/\(\).,а-яёА-ЯЁ]+$/u', $col)) {
                    $escaped      = str_replace("'", "''", $col);
                    $orderParts[] = "(r.data ->> '{$escaped}') {$dir} NULLS LAST";
                }
            }
        }
        $orderParts[] = 'r.id ASC';
        $orderSql     = implode(', ', $orderParts);

        $rows = $this->connection->fetchAllAssociative(
            "SELECT r.id, r.data, f.project, f.name AS file_name
             FROM media_rows r
             JOIN media_files f ON f.id = r.file_id
             WHERE {$whereSql}
             ORDER BY {$orderSql}
             LIMIT " . ($limit + 1) . " OFFSET " . $offset,
            $params,
        );

        $hasMore = count($rows) > $limit;
        if ($hasMore) {
            array_pop($rows);
        }

        $totalWhere  = ["status = 'active'"];
        $totalParams = [];
        if ($team !== null) {
            $totalWhere[]        = 'project = :team';
            $totalParams['team'] = $team;
        }
        $total = (int) $this->connection->fetchOne(
            'SELECT COALESCE(SUM(rows_count), 0) FROM media_files WHERE ' . implode(' AND ', $totalWhere),
            $totalParams,
        );

        $filtered = $search !== '' || ($dateCol !== '' && ($dateFrom !== '' || $dateTo !== '')) || count($filters) > 0;

        return $this->json([
            'data'     => array_map(
                static fn($r) => array_merge(
                    json_decode($r['data'], true, 512, JSON_THROW_ON_ERROR),
                    ['_id' => (int) $r['id'], '_project' => $r['project'], '_file' => $r['file_name']],
                ),
                $rows,
            ),
            'has_more' => $hasMore,
            'total'    => $total,
            'filtered' => $filtered,
        ]);
    }

    #[Route('/api/values', methods: ['GET'])]
    public function values(Request $request): JsonResponse
    {
        $col  = trim((string) $request->query->get('col', ''));
        $team = $request->query->get('team') ?: null;

        if ($col === '' || !preg_match('/^[\w\s\-\/\(\).,а-яёА-ЯЁ]+$/u', $col)) {
            return $this->json([]);
        }

        $escaped = str_replace("'", "''", $col);
        $where   = ["f.status = 'active'", "r.data ->> '{$escaped}' IS NOT NULL", "r.data ->> '{$escaped}' <> ''"];
        $params  = [];

        if ($team !== null) {
            $where[]        = 'f.project = :team';
            $params['team'] = $team;
        }

        $values = $this->connection->fetchFirstColumn(
            "SELECT DISTINCT r.data ->> '{$escaped}'
             FROM media_rows r
             JOIN media_files f ON f.id = r.file_id
             WHERE " . implode(' AND ', $where) . "
             ORDER BY 1
             LIMIT 200",
            $params,
        );

        return $this->json($values);
    }
}

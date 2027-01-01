<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Env;
use App\Core\ExpenseDb;
use PDO;
use RuntimeException;

final class ExpenseService
{
    private const DEFAULT_BASE = 'https://tr.anthemknight.tech';

    /**
     * @param array{page:int,per_page:int,q:string,person_id:int,category_id:int} $filters
     * @return array{0: list<array<string,mixed>>, 1: array{page:int,per_page:int,total:int,pages:int}}
     */
    public function list(array $filters): array
    {
        if (ExpenseDb::configured()) {
            return $this->listFromDb($filters);
        }
        return $this->listFromApi($filters);
    }

    /**
     * Ledger Available Balance for one person.
     * Balance = received − given − check entries. Negative values are kept.
     *
     * @return array{person_id:int,person_name:string,available_balance:string}|null
     */
    public function personBalance(int $personId): ?array
    {
        if ($personId <= 0) {
            return null;
        }
        if (ExpenseDb::configured()) {
            return $this->personBalanceFromDb($personId);
        }
        return $this->personBalanceFromApi($personId);
    }

    /**
     * Sum of check-entry amounts for the given filters.
     *
     * @return array{total:string,person_id:int,person_name:string,category_id:int,category_name:string}
     */
    public function amountTotal(int $personId = 0, int $categoryId = 0, ?string $from = null, ?string $to = null): array
    {
        $from = $this->normalizeDate($from);
        $to = $this->normalizeDate($to);
        if (ExpenseDb::configured()) {
            return $this->amountTotalFromDb($personId, $categoryId, $from, $to);
        }
        return $this->amountTotalFromApi($personId, $categoryId, $from, $to);
    }

    /**
     * @return array{persons: list<array{id:int,name:string}>, categories: list<array{id:int,name:string}>}
     */
    public function filters(): array
    {
        if (ExpenseDb::configured()) {
            $pdo = ExpenseDb::pdo();
            $persons = $pdo->query('SELECT id, name FROM persons ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
            $categories = $pdo->query('SELECT id, name FROM categories ORDER BY name ASC')->fetchAll(PDO::FETCH_ASSOC);
            return [
                'persons' => $this->mapNamedRows($persons),
                'categories' => $this->mapNamedRows($categories),
            ];
        }

        $persons = $this->apiGet('/api/persons/list.php');
        $categories = $this->apiGet('/api/categories/list.php');
        return [
            'persons' => $this->mapNamedRows(is_array($persons['data'] ?? null) ? $persons['data'] : []),
            'categories' => $this->mapNamedRows(is_array($categories['data'] ?? null) ? $categories['data'] : []),
        ];
    }

    /**
     * @param array{page:int,per_page:int,q:string,person_id:int,category_id:int} $filters
     * @return array{0: list<array<string,mixed>>, 1: array{page:int,per_page:int,total:int,pages:int}}
     */
    private function listFromDb(array $filters): array
    {
        $pdo = ExpenseDb::pdo();
        $page = $filters['page'];
        $perPage = $filters['per_page'];
        $where = [];
        $params = [];

        if ($filters['q'] !== '') {
            $where[] = '(e.notes LIKE ? OR p.name LIKE ? OR c.name LIKE ? OR CAST(e.amount AS CHAR) LIKE ?)';
            $like = '%' . $filters['q'] . '%';
            array_push($params, $like, $like, $like, $like);
        }
        if ($filters['person_id'] > 0) {
            $where[] = 'e.person_id = ?';
            $params[] = $filters['person_id'];
        }
        if ($filters['category_id'] > 0) {
            $where[] = 'e.category_id = ?';
            $params[] = $filters['category_id'];
        }

        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $count = $pdo->prepare(
            "SELECT COUNT(*) FROM entries e
             INNER JOIN persons p ON p.id = e.person_id
             INNER JOIN categories c ON c.id = e.category_id
             {$whereSql}"
        );
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT e.id, e.amount, e.notes, e.person_id, e.category_id, e.image, e.created_at,
                       p.name AS person_name, c.name AS category_name
                FROM entries e
                INNER JOIN persons p ON p.id = e.person_id
                INNER JOIN categories c ON c.id = e.category_id
                {$whereSql}
                ORDER BY e.created_at ASC, e.id ASC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = [];
        foreach ($stmt->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $rows[] = $this->shapeEntry($row);
        }

        return [$rows, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]];
    }

    /**
     * @param array{page:int,per_page:int,q:string,person_id:int,category_id:int} $filters
     * @return array{0: list<array<string,mixed>>, 1: array{page:int,per_page:int,total:int,pages:int}}
     */
    private function listFromApi(array $filters): array
    {
        $query = [];
        if ($filters['q'] !== '') {
            $query['q'] = $filters['q'];
        }
        if ($filters['person_id'] > 0) {
            $query['person_id'] = (string) $filters['person_id'];
        }
        if ($filters['category_id'] > 0) {
            $query['category_id'] = (string) $filters['category_id'];
        }

        $items = [];
        $total = 0;
        $page = 1;
        $guard = 0;
        do {
            $query['page'] = (string) $page;
            $query['limit'] = '50';
            $payload = $this->apiGet('/api/entries/list.php?' . http_build_query($query));
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $batch = is_array($data['items'] ?? null) ? $data['items'] : [];
            $total = (int) ($data['total'] ?? $total);
            foreach ($batch as $item) {
                if (is_array($item)) {
                    $items[] = $item;
                }
            }
            $hasMore = !empty($data['has_more']);
            $page++;
            $guard++;
        } while ($hasMore && $guard < 200);

        $items = array_reverse($items);
        $perPage = $filters['per_page'];
        $pages = max(1, (int) ceil($total / max(1, $perPage)));
        $offset = ($filters['page'] - 1) * $perPage;
        $slice = array_slice($items, $offset, $perPage);

        $rows = [];
        foreach ($slice as $item) {
            $rows[] = $this->shapeEntry($item);
        }

        return [$rows, [
            'page' => $filters['page'],
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]];
    }

    /**
     * @return array{person_id:int,person_name:string,available_balance:string}|null
     */
    private function personBalanceFromDb(int $personId): ?array
    {
        $pdo = ExpenseDb::pdo();
        $personStmt = $pdo->prepare('SELECT id, name FROM persons WHERE id = ?');
        $personStmt->execute([$personId]);
        $person = $personStmt->fetch(PDO::FETCH_ASSOC);
        if (!is_array($person)) {
            return null;
        }

        $recvStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM money_transactions WHERE to_person_id = ?');
        $recvStmt->execute([$personId]);
        $received = Money::normalize((string) $recvStmt->fetchColumn());

        $givenStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM money_transactions WHERE from_person_id = ?');
        $givenStmt->execute([$personId]);
        $given = Money::normalize((string) $givenStmt->fetchColumn());

        $entryStmt = $pdo->prepare('SELECT COALESCE(SUM(amount), 0) FROM entries WHERE person_id = ?');
        $entryStmt->execute([$personId]);
        $entries = Money::normalize((string) $entryStmt->fetchColumn());

        return [
            'person_id' => (int) $person['id'],
            'person_name' => (string) $person['name'],
            'available_balance' => Money::sub(Money::sub($received, $given), $entries),
        ];
    }

    /**
     * @return array{total:string,person_id:int,person_name:string,category_id:int,category_name:string}
     */
    private function amountTotalFromDb(int $personId, int $categoryId, ?string $from, ?string $to): array
    {
        $pdo = ExpenseDb::pdo();
        $where = [];
        $params = [];
        if ($personId > 0) {
            $where[] = 'e.person_id = ?';
            $params[] = $personId;
        }
        if ($categoryId > 0) {
            $where[] = 'e.category_id = ?';
            $params[] = $categoryId;
        }
        if ($from !== null) {
            $where[] = 'DATE(e.created_at) >= ?';
            $params[] = $from;
        }
        if ($to !== null) {
            $where[] = 'DATE(e.created_at) <= ?';
            $params[] = $to;
        }
        $whereSql = $where !== [] ? ('WHERE ' . implode(' AND ', $where)) : '';

        $sumStmt = $pdo->prepare(
            "SELECT COALESCE(SUM(e.amount), 0)
             FROM entries e
             INNER JOIN persons p ON p.id = e.person_id
             INNER JOIN categories c ON c.id = e.category_id
             {$whereSql}"
        );
        $sumStmt->execute($params);

        $personName = '';
        $categoryName = '';
        if ($personId > 0) {
            $personStmt = $pdo->prepare('SELECT name FROM persons WHERE id = ?');
            $personStmt->execute([$personId]);
            $personName = (string) ($personStmt->fetchColumn() ?: '');
        }
        if ($categoryId > 0) {
            $categoryStmt = $pdo->prepare('SELECT name FROM categories WHERE id = ?');
            $categoryStmt->execute([$categoryId]);
            $categoryName = (string) ($categoryStmt->fetchColumn() ?: '');
        }

        return [
            'total' => Money::normalize((string) $sumStmt->fetchColumn()),
            'person_id' => $personId,
            'person_name' => $personName,
            'category_id' => $categoryId,
            'category_name' => $categoryName,
        ];
    }

    /**
     * @return array{total:string,person_id:int,person_name:string,category_id:int,category_name:string}
     */
    private function amountTotalFromApi(int $personId, int $categoryId, ?string $from, ?string $to): array
    {
        $query = [];
        if ($personId > 0) {
            $query['person_id'] = (string) $personId;
        }
        if ($categoryId > 0) {
            $query['category_id'] = (string) $categoryId;
        }
        if ($from !== null) {
            $query['date_from'] = $from;
        }
        if ($to !== null) {
            $query['date_to'] = $to;
        }

        $total = '0.00';
        $personName = '';
        $categoryName = '';
        $page = 1;
        $guard = 0;
        do {
            $query['page'] = (string) $page;
            $query['limit'] = '50';
            $payload = $this->apiGet('/api/entries/list.php?' . http_build_query($query));
            $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
            $items = is_array($data['items'] ?? null) ? $data['items'] : [];
            foreach ($items as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $total = Money::add($total, Money::normalize((string) ($item['amount'] ?? '0')));
                if ($personName === '' && isset($item['person_name'])) {
                    $personName = (string) $item['person_name'];
                }
                if ($categoryName === '' && isset($item['category_name'])) {
                    $categoryName = (string) $item['category_name'];
                }
            }
            $hasMore = !empty($data['has_more']);
            $page++;
            $guard++;
        } while ($hasMore && $guard < 200);

        if ($personId > 0 && $personName === '') {
            $personName = $this->namedFilterName('persons', $personId);
        }
        if ($categoryId > 0 && $categoryName === '') {
            $categoryName = $this->namedFilterName('categories', $categoryId);
        }

        return [
            'total' => Money::normalize($total),
            'person_id' => $personId,
            'person_name' => $personName,
            'category_id' => $categoryId,
            'category_name' => $categoryName,
        ];
    }

    private function namedFilterName(string $kind, int $id): string
    {
        $filters = $this->filters();
        $rows = $kind === 'categories' ? $filters['categories'] : $filters['persons'];
        foreach ($rows as $row) {
            if ((int) $row['id'] === $id) {
                return (string) $row['name'];
            }
        }
        return '';
    }

    private function normalizeDate(?string $date): ?string
    {
        if ($date === null) {
            return null;
        }
        $date = trim($date);
        if ($date === '' || preg_match('/^\d{4}-\d{2}-\d{2}$/', $date) !== 1) {
            return null;
        }
        return $date;
    }

    /**
     * @return array{person_id:int,person_name:string,available_balance:string}|null
     */
    private function personBalanceFromApi(int $personId): ?array
    {
        $payload = $this->apiGet('/api/ledger/person_summary.php?person_id=' . $personId);
        $data = is_array($payload['data'] ?? null) ? $payload['data'] : [];
        if ($data === []) {
            return null;
        }
        return [
            'person_id' => (int) ($data['person_id'] ?? $personId),
            'person_name' => (string) ($data['person_name'] ?? ''),
            'available_balance' => Money::normalize((string) ($data['balance'] ?? '0')),
        ];
    }

    /** @param array<string,mixed> $row */
    private function shapeEntry(array $row): array
    {
        $image = isset($row['image']) ? (string) $row['image'] : '';
        $imageUrl = isset($row['image_url']) ? (string) $row['image_url'] : '';

        return [
            'id' => (int) ($row['id'] ?? 0),
            'person_id' => (int) ($row['person_id'] ?? 0),
            'person_name' => (string) ($row['person_name'] ?? ''),
            'category_id' => (int) ($row['category_id'] ?? 0),
            'category_name' => (string) ($row['category_name'] ?? ''),
            'notes' => isset($row['notes']) && $row['notes'] !== null ? (string) $row['notes'] : '',
            'amount' => Money::normalize((string) ($row['amount'] ?? '0')),
            'created_at' => (string) ($row['created_at'] ?? ''),
            'image_url' => $this->publicImageUrl($image, $imageUrl),
        ];
    }

    private function publicImageUrl(string $image, string $imageUrl): ?string
    {
        $file = $image !== '' ? $image : $imageUrl;
        if ($file === '') {
            return null;
        }
        $path = parse_url($file, PHP_URL_PATH);
        $baseName = basename(is_string($path) && $path !== '' ? $path : $file);
        if ($baseName === '' || $baseName === '.' || $baseName === '..') {
            return null;
        }
        if (!preg_match('/^[A-Za-z0-9._-]+$/', $baseName)) {
            return null;
        }
        return $this->publicBase() . '/uploads/' . rawurlencode($baseName);
    }

    /** @param list<array<string,mixed>> $rows
     *  @return list<array{id:int,name:string}>
     */
    private function mapNamedRows(array $rows): array
    {
        $out = [];
        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $out[] = [
                'id' => (int) ($row['id'] ?? 0),
                'name' => (string) ($row['name'] ?? ''),
            ];
        }
        return $out;
    }

    /** @return array<string,mixed> */
    private function apiGet(string $path): array
    {
        $url = $this->apiBase() . $path;
        $raw = $this->httpGet($url);
        $json = json_decode($raw, true);
        if (!is_array($json) || empty($json['success'])) {
            $message = is_array($json) ? (string) ($json['message'] ?? 'Expense API request failed.') : 'Expense API request failed.';
            throw new RuntimeException($message);
        }
        return $json;
    }

    private function httpGet(string $url): string
    {
        if (!function_exists('curl_init')) {
            throw new RuntimeException('Expense data could not be loaded.');
        }

        $ch = curl_init($url);
        if ($ch === false) {
            throw new RuntimeException('Expense data could not be loaded.');
        }

        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_CONNECTTIMEOUT => 8,
            CURLOPT_TIMEOUT => 15,
            CURLOPT_HTTPHEADER => ['Accept: application/json'],
            CURLOPT_USERAGENT => 'Trivyom-DNJT-Expense/1.0',
        ]);
        $body = curl_exec($ch);
        $status = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err = curl_error($ch);

        if (!is_string($body) || $body === '' || $status < 200 || $status >= 300) {
            throw new RuntimeException($err !== '' ? 'Expense site is unreachable.' : 'Expense data could not be loaded.');
        }

        return $body;
    }

    private function apiBase(): string
    {
        $base = trim((string) (Env::get('EXPENSE_API_BASE', self::DEFAULT_BASE) ?: self::DEFAULT_BASE));
        return rtrim($base, '/');
    }

    private function publicBase(): string
    {
        $base = trim((string) (Env::get('EXPENSE_PUBLIC_URL', '') ?: ''));
        if ($base === '') {
            $base = $this->apiBase();
        }
        return rtrim($base, '/');
    }
}

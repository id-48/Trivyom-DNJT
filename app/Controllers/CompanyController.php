<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Db;
use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use PDO;

final class CompanyController
{
    public function index(Request $request): void
    {
        Response::html(View::render('companies/index', [
            'pageTitle' => 'Company',
            'activeNav' => 'companies',
        ]));
    }

    public function list(Request $request): void
    {
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }
        $q = trim((string) $request->query('q', ''));

        $where = '';
        $params = [];
        if ($q !== '') {
            $where = 'WHERE c.name LIKE ? OR c.phone LIKE ? OR c.email LIKE ?';
            $like = '%' . $q . '%';
            $params = [$like, $like, $like];
        }

        $pdo = Db::pdo();
        $countStmt = $pdo->prepare("SELECT COUNT(*) FROM companies c {$where}");
        $countStmt->execute($params);
        $total = (int) $countStmt->fetchColumn();
        $pages = max(1, (int) ceil($total / $perPage));
        $offset = ($page - 1) * $perPage;

        $sql = "SELECT c.*,
                  (SELECT COUNT(*) FROM auction_lots al WHERE al.company_id = c.id) AS lots_count
                FROM companies c
                {$where}
                ORDER BY c.name ASC
                LIMIT {$perPage} OFFSET {$offset}";
        $stmt = $pdo->prepare($sql);
        $stmt->execute($params);
        $rows = $stmt->fetchAll(PDO::FETCH_ASSOC);

        Response::json(true, $rows, null, [
            'page' => $page,
            'per_page' => $perPage,
            'total' => $total,
            'pages' => $pages,
        ]);
    }

    public function options(Request $request): void
    {
        $q = trim((string) $request->query('q', ''));
        $params = [];
        $where = '';
        if ($q !== '') {
            $where = 'WHERE name LIKE ?';
            $params[] = '%' . $q . '%';
        }
        $stmt = Db::pdo()->prepare("SELECT id, name FROM companies {$where} ORDER BY name ASC LIMIT 50");
        $stmt->execute($params);
        Response::json(true, $stmt->fetchAll(PDO::FETCH_ASSOC));
    }

    public function store(Request $request): void
    {
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            Response::json(false, null, 'Name is required', null, 422);
            return;
        }
        try {
            $stmt = Db::pdo()->prepare('INSERT INTO companies (name, phone, email, address) VALUES (?, ?, ?, ?)');
            $stmt->execute([
                $name,
                $this->nullIfEmpty($request->input('phone')),
                $this->nullIfEmpty($request->input('email')),
                $this->nullIfEmpty($request->input('address')),
            ]);
            Response::json(true, ['id' => (int) Db::pdo()->lastInsertId()]);
        } catch (\PDOException $e) {
            Response::json(false, null, 'Company name already exists', null, 422);
        }
    }

    public function update(Request $request): void
    {
        $id = (int) $request->param('id');
        $name = trim((string) $request->input('name', ''));
        if ($name === '') {
            Response::json(false, null, 'Name is required', null, 422);
            return;
        }
        try {
            $stmt = Db::pdo()->prepare('UPDATE companies SET name = ?, phone = ?, email = ?, address = ? WHERE id = ?');
            $stmt->execute([
                $name,
                $this->nullIfEmpty($request->input('phone')),
                $this->nullIfEmpty($request->input('email')),
                $this->nullIfEmpty($request->input('address')),
                $id,
            ]);
            Response::json(true, ['id' => $id]);
        } catch (\PDOException $e) {
            Response::json(false, null, 'Company name already exists', null, 422);
        }
    }

    public function destroy(Request $request): void
    {
        $id = (int) $request->param('id');
        $pdo = Db::pdo();
        $c1 = $pdo->prepare('SELECT COUNT(*) FROM auction_lots WHERE company_id = ?');
        $c1->execute([$id]);
        $lotCount = (int) $c1->fetchColumn();
        $c2 = $pdo->prepare('SELECT COUNT(*) FROM invoice_items WHERE company_id = ?');
        $c2->execute([$id]);
        $itemCount = (int) $c2->fetchColumn();
        if ($lotCount > 0 || $itemCount > 0) {
            Response::json(false, null, 'Company is referenced by lots or invoice items and cannot be deleted', null, 422);
            return;
        }
        $del = $pdo->prepare('DELETE FROM companies WHERE id = ?');
        $del->execute([$id]);
        Response::json(true, ['deleted' => true]);
    }

    private function nullIfEmpty(mixed $v): ?string
    {
        $s = trim((string) ($v ?? ''));
        return $s === '' ? null : $s;
    }
}

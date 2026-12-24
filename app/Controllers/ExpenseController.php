<?php
declare(strict_types=1);

namespace App\Controllers;

use App\Core\Request;
use App\Core\Response;
use App\Core\View;
use App\Services\ExpenseService;
use Throwable;

final class ExpenseController
{
    public function index(Request $request): void
    {
        Response::html(View::render('expenses/index', [
            'pageTitle' => 'Expense',
            'activeNav' => 'expenses',
        ]));
    }

    public function list(Request $request): void
    {
        $page = max(1, $request->intQuery('page', 1));
        $perPage = $request->intQuery('per_page', 10);
        if (!in_array($perPage, [10, 25, 50], true)) {
            $perPage = 10;
        }

        try {
            $personId = $request->intQuery('person_id', 0);
            $service = new ExpenseService();
            [$rows, $meta] = $service->list([
                'page' => $page,
                'per_page' => $perPage,
                'q' => trim((string) $request->query('q', '')),
                'person_id' => $personId,
                'category_id' => $request->intQuery('category_id', 0),
            ]);
            if ($personId > 0) {
                $balance = $service->personBalance($personId);
                if ($balance !== null) {
                    $meta['person_id'] = $balance['person_id'];
                    $meta['person_name'] = $balance['person_name'];
                    $meta['available_balance'] = $balance['available_balance'];
                }
            }
            Response::json(true, $rows, null, $meta);
        } catch (Throwable $e) {
            Response::json(false, null, $e->getMessage() !== '' ? $e->getMessage() : 'Failed to load expenses.', null, 502);
        }
    }

    public function filters(Request $request): void
    {
        try {
            Response::json(true, (new ExpenseService())->filters());
        } catch (Throwable $e) {
            Response::json(false, null, $e->getMessage() !== '' ? $e->getMessage() : 'Failed to load expense filters.', null, 502);
        }
    }
}

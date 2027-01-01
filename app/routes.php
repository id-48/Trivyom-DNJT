<?php
declare(strict_types=1);

use App\Controllers\AuctionController;
use App\Controllers\AuthController;
use App\Controllers\CompanyController;
use App\Controllers\DashboardController;
use App\Controllers\DeliveryController;
use App\Controllers\ExpenseController;
use App\Controllers\GiftController;
use App\Controllers\InvoiceController;
use App\Controllers\KitController;
use App\Controllers\ProfileController;
use App\Controllers\SettlementController;
use App\Controllers\StockController;
use App\Core\Router;

$router = new Router();

$router->get('/login', [AuthController::class, 'showLogin'], false);
$router->post('/login', [AuthController::class, 'login'], false);
$router->post('/logout', [AuthController::class, 'logout']);

$router->get('/', [DashboardController::class, 'index']);
$router->get('/api/dashboard/stats', [DashboardController::class, 'stats']);
$router->get('/receipts', [DashboardController::class, 'receipts']);
$router->get('/api/dashboard/receipts', [DashboardController::class, 'receiptsList']);
$router->get('/profile/password', [ProfileController::class, 'showPassword']);
$router->post('/profile/password', [ProfileController::class, 'updatePassword']);

$router->get('/_kit', [KitController::class, 'index']);

$router->get('/auctions', [AuctionController::class, 'index']);
$router->get('/api/auctions', [AuctionController::class, 'list']);
$router->post('/api/auctions', [AuctionController::class, 'store']);
$router->delete('/api/auctions/{id}', [AuctionController::class, 'destroy']);
$router->get('/api/auctions/options', [AuctionController::class, 'options']);
$router->get('/auctions/{id}/file', [AuctionController::class, 'downloadFile']);

$router->get('/companies', [CompanyController::class, 'index']);
$router->get('/api/companies', [CompanyController::class, 'list']);
$router->get('/api/companies/options', [CompanyController::class, 'options']);
$router->post('/api/companies', [CompanyController::class, 'store']);
$router->put('/api/companies/{id}', [CompanyController::class, 'update']);
$router->delete('/api/companies/{id}', [CompanyController::class, 'destroy']);

$router->get('/invoices', [InvoiceController::class, 'index']);
$router->get('/api/invoices', [InvoiceController::class, 'list']);
$router->post('/api/invoices/parse', [InvoiceController::class, 'parse']);
$router->post('/api/invoices', [InvoiceController::class, 'store']);
$router->patch('/api/invoices/{id}/status', [InvoiceController::class, 'updateStatus']);
$router->delete('/api/invoices/{id}', [InvoiceController::class, 'destroy']);
$router->get('/api/invoices/{id}/items', [InvoiceController::class, 'items']);
$router->get('/api/invoice-items/by-certificate', [InvoiceController::class, 'findByCertificate']);
$router->patch('/api/invoice-items/{id}', [InvoiceController::class, 'updateItem']);
$router->delete('/api/invoice-items/{id}', [InvoiceController::class, 'destroyItem']);
$router->get('/invoices/{id}/pdf', [InvoiceController::class, 'pdf']);

$router->get('/settlements', [SettlementController::class, 'index']);
$router->get('/api/settlements/companies', [SettlementController::class, 'companies']);
$router->get('/api/settlements/companies/{id}/items', [SettlementController::class, 'items']);
$router->post('/api/settlements', [SettlementController::class, 'store']);

$router->get('/expenses', [ExpenseController::class, 'index']);
$router->get('/api/expenses', [ExpenseController::class, 'list']);
$router->get('/api/expenses/filters', [ExpenseController::class, 'filters']);

$router->get('/gifts', [GiftController::class, 'index']);
$router->get('/api/gifts', [GiftController::class, 'list']);
$router->post('/api/gifts', [GiftController::class, 'store']);
$router->get('/api/gifts/clients', [GiftController::class, 'clients']);
$router->put('/api/gifts/{id}', [GiftController::class, 'update']);
$router->delete('/api/gifts/{id}', [GiftController::class, 'destroy']);
$router->get('/api/stocks', [StockController::class, 'list']);
$router->post('/api/stocks', [StockController::class, 'store']);
$router->get('/api/stocks/shapes', [StockController::class, 'shapes']);
$router->post('/api/stocks/shapes', [StockController::class, 'storeShape']);
$router->put('/api/stocks/{id}', [StockController::class, 'update']);
$router->delete('/api/stocks/{id}', [StockController::class, 'destroy']);

$router->get('/delivery', [DeliveryController::class, 'index']);
$router->get('/api/delivery', [DeliveryController::class, 'list']);

return $router;

<?php
declare(strict_types=1);

namespace Tests;

use App\Core\Db;
use App\Core\Env;
use App\Services\AuctionImportService;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use PHPUnit\Framework\TestCase;

final class AuctionImportTest extends TestCase
{
    private string $tmpXlsx;

    protected function setUp(): void
    {
        Env::load(dirname(__DIR__) . '/.env');
        try {
            Db::pdo()->query('SELECT 1');
        } catch (\Throwable $e) {
            $this->markTestSkipped('Database not available: ' . $e->getMessage());
        }

        $this->tmpXlsx = sys_get_temp_dir() . '/auction_test_' . bin2hex(random_bytes(4)) . '.xlsx';
        $this->writeMiniWorkbook($this->tmpXlsx);
    }

    protected function tearDown(): void
    {
        if (!empty($this->tmpXlsx) && is_file($this->tmpXlsx)) {
            @unlink($this->tmpXlsx);
        }
    }

    public function testImportsMergedLotsAndCompanies(): void
    {
        $pdo = Db::pdo();
        $auctionNo = 880000 + random_int(1, 9999);
        $pdo->prepare('DELETE FROM auctions WHERE auction_no = ?')->execute([$auctionNo]);

        $result = (new AuctionImportService())->import($auctionNo, [
            'name' => 'mini.xlsx',
            'tmp_name' => $this->tmpXlsx,
            'error' => UPLOAD_ERR_OK,
            'size' => filesize($this->tmpXlsx),
        ]);

        $this->assertSame(5, $result['total_lots']);
        $this->assertGreaterThanOrEqual(1, $result['companies_new']);

        $stmt = $pdo->prepare('SELECT COUNT(*) FROM auction_lots WHERE auction_id = ?');
        $stmt->execute([$result['auction_id']]);
        $this->assertSame(5, (int) $stmt->fetchColumn());

        $blank = $pdo->prepare(
            'SELECT COUNT(*) FROM auction_lots WHERE auction_id = ? AND certificate_number IS NULL'
        );
        $blank->execute([$result['auction_id']]);
        $this->assertSame(1, (int) $blank->fetchColumn());

        $pdo->prepare('DELETE FROM auctions WHERE id = ?')->execute([$result['auction_id']]);
    }

    public function testImportsFinalSheetCsv(): void
    {
        $pdo = Db::pdo();
        $auctionNo = 860000 + random_int(1, 9999);
        $pdo->prepare('DELETE FROM auctions WHERE auction_no = ?')->execute([$auctionNo]);

        $path = sys_get_temp_dir() . '/auction_final_' . bin2hex(random_bytes(4)) . '.csv';
        $fh = fopen($path, 'wb');
        fputcsv($fh, [
            'Lot', 'Title', 'Description', 'Price', 'Price Base', 'Price / carat',
            'Img URL', 'Video URL', 'Supplier Name', 'Stock Number', 'Certificate Number',
            'Certificate URL', 'Vendor Phone',
        ]);
        for ($i = 1; $i <= 3; $i++) {
            fputcsv($fh, [
                $i,
                "CSV title $i",
                "Desc $i",
                100 + $i,
                80 + $i,
                10,
                'https://example.com/img.jpg',
                'https://example.com/v',
                'CSV Supplier',
                "ST-$i",
                "CERT$i",
                'https://example.com/c',
                '555-0100',
            ]);
        }
        fclose($fh);

        try {
            $result = (new AuctionImportService())->import($auctionNo, [
                'name' => 'HiBid Final sheet.csv',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($path),
            ]);
            $this->assertSame(3, $result['total_lots']);
            $stmt = $pdo->prepare('SELECT title, company_id FROM auction_lots WHERE auction_id = ? ORDER BY lot_no');
            $stmt->execute([$result['auction_id']]);
            $lots = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertSame('CSV title 1', $lots[0]['title']);
            $this->assertNotNull($lots[0]['company_id']);
            $pdo->prepare('DELETE FROM auctions WHERE id = ?')->execute([$result['auction_id']]);
        } finally {
            @unlink($path);
        }
    }

    public function testImportsFinalSheetOnlyWithCompanies(): void
    {
        $pdo = Db::pdo();
        $auctionNo = 870000 + random_int(1, 9999);
        $pdo->prepare('DELETE FROM auctions WHERE auction_no = ?')->execute([$auctionNo]);

        $path = sys_get_temp_dir() . '/auction_final_only_' . bin2hex(random_bytes(4)) . '.xlsx';
        $this->writeFinalOnlyWorkbook($path);

        try {
            $result = (new AuctionImportService())->import($auctionNo, [
                'name' => 'HiBid Final sheet.xlsx',
                'tmp_name' => $path,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($path),
            ]);

            $this->assertSame(4, $result['total_lots']);
            $this->assertGreaterThanOrEqual(1, $result['companies_new']);

            $stmt = $pdo->prepare(
                'SELECT lot_no, title, final_title, company_id, price_base, certificate_number
                 FROM auction_lots WHERE auction_id = ? ORDER BY lot_no'
            );
            $stmt->execute([$result['auction_id']]);
            $lots = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertCount(4, $lots);
            $this->assertNotNull($lots[0]['company_id']);
            $this->assertSame('Final title 1', $lots[0]['title']);
            $this->assertSame('Final title 1', $lots[0]['final_title']);
            $this->assertSame('81.00', $lots[0]['price_base']);
            $this->assertSame('CERT1', $lots[0]['certificate_number']);

            $pdo->prepare('DELETE FROM auctions WHERE id = ?')->execute([$result['auction_id']]);
        } finally {
            @unlink($path);
        }
    }

    public function testImportsLeadWorkbookWithoutCompany(): void
    {
        $pdo = Db::pdo();
        $auctionNo = 890000 + random_int(1, 9999);
        $pdo->prepare('DELETE FROM auctions WHERE auction_no = ?')->execute([$auctionNo]);

        $leadPath = sys_get_temp_dir() . '/auction_lead_' . bin2hex(random_bytes(4)) . '.xlsx';
        $this->writeLeadWorkbook($leadPath);

        try {
            $result = (new AuctionImportService())->import($auctionNo, [
                'name' => 'Auction_139_diamond.xlsx',
                'tmp_name' => $leadPath,
                'error' => UPLOAD_ERR_OK,
                'size' => filesize($leadPath),
            ]);

            $this->assertSame(3, $result['total_lots']);
            $this->assertSame(0, $result['companies_new']);

            $stmt = $pdo->prepare(
                'SELECT lot_no, title, company_id FROM auction_lots WHERE auction_id = ? ORDER BY lot_no'
            );
            $stmt->execute([$result['auction_id']]);
            $lots = $stmt->fetchAll(\PDO::FETCH_ASSOC);
            $this->assertCount(3, $lots);
            $this->assertNull($lots[0]['company_id']);
            $this->assertSame('$100, Lead title 1', $lots[0]['title']);
            $this->assertSame('$200, Lead title 2', $lots[1]['title']);

            $pdo->prepare('DELETE FROM auctions WHERE id = ?')->execute([$result['auction_id']]);
        } finally {
            @unlink($leadPath);
        }
    }

    private function writeFinalOnlyWorkbook(string $path): void
    {
        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('HiBid Final sheet');
        $headers = [
            'Lot', 'Title', 'Description', 'Price', 'Price Base', 'Price / carat',
            'Img URL', 'Video URL', 'Supplier Name', 'Stock Number', 'Certificate Number',
            'Certificate URL', 'Vendor Phone',
        ];
        $sheet->fromArray($headers, null, 'A1');
        for ($i = 1; $i <= 4; $i++) {
            $sheet->fromArray([
                $i,
                "Final title $i",
                "Desc $i",
                100 + $i,
                80 + $i,
                10,
                'https://example.com/img.jpg',
                'https://example.com/v',
                $i <= 2 ? 'Supplier Final A' : 'Supplier Final B',
                "ST-$i",
                "CERT$i",
                'https://example.com/c',
                '555-0100',
            ], null, 'A' . ($i + 1));
        }
        (new Xlsx($ss))->save($path);
    }

    private function writeLeadWorkbook(string $path): void
    {
        $ss = new Spreadsheet();
        $sheet = $ss->getActiveSheet();
        $sheet->setTitle('Auction 139');
        $headers = [
            'Lot', 'Code', 'Retail Value', 'Appraised Value', 'Lead', 'Description',
            'Start Bid', 'Min Est Each', 'Max Est Each', 'Youtube Link', 'Certificate Number',
        ];
        $sheet->fromArray($headers, null, 'A1');
        for ($i = 1; $i <= 3; $i++) {
            $sheet->fromArray([
                $i,
                1000 + $i,
                2000 + $i,
                null,
                '$' . ($i * 100) . ', Lead title ' . $i,
                "Desc $i",
                50 + $i,
                100,
                200,
                'https://example.com/v',
                "CERT$i",
            ], null, 'A' . ($i + 1));
        }
        (new Xlsx($ss))->save($path);
    }

    private function writeMiniWorkbook(string $path): void
    {
        $ss = new Spreadsheet();
        $final = $ss->getActiveSheet();
        $final->setTitle('HiBid Final sheet');
        $finalHeaders = [
            'Lot', 'Title', 'Description', 'Price', 'Price Base', 'Price / carat',
            'Img URL', 'Video URL', 'Supplier Name', 'Stock Number', 'Certificate Number',
            'Certificate URL', 'Vendor Phone',
        ];
        $final->fromArray($finalHeaders, null, 'A1');
        for ($i = 1; $i <= 5; $i++) {
            $final->fromArray([
                $i,
                "Final title $i",
                "Desc $i",
                100 + $i,
                80 + $i,
                10,
                'https://example.com/img.jpg',
                'https://example.com/v',
                $i <= 3 ? 'Supplier A' : 'Supplier B',
                "ST-$i",
                $i === 3 ? null : "CERT$i",
                'https://example.com/c',
                '555-0100',
            ], null, 'A' . ($i + 1));
        }

        $upload = $ss->createSheet();
        $upload->setTitle('Upload Auction');
        $uploadHeaders = [
            'Lot', 'Code', 'Retail value', 'Appraised value', 'Title', 'Description',
            'Start bid', 'Min Est each', 'Max Est each', 'Video URL',
        ];
        $upload->fromArray($uploadHeaders, null, 'A1');
        for ($i = 1; $i <= 5; $i++) {
            $upload->fromArray([
                $i,
                1000 + $i,
                2000 + $i,
                null,
                "\$" . (2000 + $i) . ", title $i",
                "Desc $i",
                50 + $i,
                100,
                200,
                'https://example.com/v',
            ], null, 'A' . ($i + 1));
        }

        (new Xlsx($ss))->save($path);
    }
}

<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PDO;

final class AuctionImportService
{
    /**
     * @return array{auction_id:int,total_lots:int,companies_total:int,companies_new:int,warnings:list<string>}
     */
    public function import(int $auctionNo, array $file): array
    {
        if ($auctionNo <= 0) {
            throw new \InvalidArgumentException('Auction No is reserved');
        }
        $format = UploadGuard::assertAuctionFile($file);
        set_time_limit(300);

        $originalName = (string) $file['name'];
        $tmp = (string) $file['tmp_name'];
        $ext = $format === 'csv' ? 'csv' : 'xlsx';
        $destRel = $auctionNo . '_' . date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.' . $ext;
        $destAbs = storage_path('Data/' . $destRel);

        if (!@copy($tmp, $destAbs)) {
            throw new \RuntimeException('Could not store uploaded file.');
        }

        $pdo = Db::pdo();
        try {
            $check = $pdo->prepare('SELECT id FROM auctions WHERE auction_no = ?');
            $check->execute([$auctionNo]);
            if ($check->fetch()) {
                throw new \InvalidArgumentException('Auction #' . $auctionNo . ' already exists');
            }

            $spreadsheet = $this->loadSpreadsheet($destAbs, $format);

            $hasUpload = $this->hasSheet($spreadsheet, 'Upload Auction');
            $finalSheet = $this->findFinalSheet($spreadsheet);

            if ($finalSheet !== null && $hasUpload) {
                $result = $this->importClassic(
                    $pdo,
                    $auctionNo,
                    $originalName,
                    $destRel,
                    $finalSheet,
                    $this->findSheet($spreadsheet, 'Upload Auction')
                );
            } elseif ($finalSheet !== null) {
                // Standalone HiBid Final sheet (.xlsx or .csv)
                $result = $this->importFinalOnly($pdo, $auctionNo, $originalName, $destRel, $finalSheet);
            } else {
                $result = $this->importLeadWorkbook($pdo, $auctionNo, $originalName, $destRel, $spreadsheet);
            }

            return $result;
        } catch (\Throwable $e) {
            Db::rollBack();
            if (is_file($destAbs)) {
                @unlink($destAbs);
            }
            throw $e;
        }
    }

    private function loadSpreadsheet(string $path, string $format): Spreadsheet
    {
        if ($format === 'csv') {
            $reader = IOFactory::createReader('Csv');
            $reader->setReadDataOnly(true);
            $reader->setInputEncoding('UTF-8');
            $reader->setDelimiter(',');
            $reader->setEnclosure('"');
            $spreadsheet = $reader->load($path);
            // Name sheet so Final-sheet detection by title also works for CSV uploads
            $sheet = $spreadsheet->getActiveSheet();
            $base = strtolower(pathinfo($path, PATHINFO_FILENAME));
            if (str_contains($base, 'upload')) {
                $sheet->setTitle('Upload Auction');
            } else {
                $sheet->setTitle('HiBid Final sheet');
            }
            return $spreadsheet;
        }

        $reader = IOFactory::createReader('Xlsx');
        $reader->setReadDataOnly(true);
        return $reader->load($path);
    }

    /**
     * Classic HiBid workbook: Final + Upload Auction sheets.
     *
     * @return array{auction_id:int,total_lots:int,companies_total:int,companies_new:int,warnings:list<string>}
     */
    private function importClassic(
        PDO $pdo,
        int $auctionNo,
        string $originalName,
        string $destRel,
        Worksheet $finalSheet,
        Worksheet $uploadSheet
    ): array {
        $finalRows = $this->sheetToAssoc($finalSheet);
        $uploadRows = $this->sheetToAssoc($uploadSheet);

        $merged = [];
        $warnings = [];
        foreach ($finalRows as $lot => $row) {
            $merged[$lot] = ['final' => $row, 'upload' => null];
        }
        foreach ($uploadRows as $lot => $row) {
            if (!isset($merged[$lot])) {
                $merged[$lot] = ['final' => null, 'upload' => $row];
                $warnings[] = "Lot {$lot} only in Upload Auction";
            } else {
                $merged[$lot]['upload'] = $row;
            }
        }
        foreach ($finalRows as $lot => $_) {
            if (!isset($uploadRows[$lot])) {
                $warnings[] = "Lot {$lot} only in HiBid Final sheet";
            }
        }

        Db::begin();
        $auctionId = $this->insertAuction($pdo, $auctionNo, $originalName, $destRel, count($merged));
        $companyCache = $this->loadCompanyCache($pdo);
        $companiesNew = 0;
        $insLot = $this->prepareLotInsert($pdo);

            foreach ($merged as $lotNo => $parts) {
                $f = $parts['final'] ?? [];
                $u = $parts['upload'] ?? [];

                $vendorPhone = $this->str($this->cell($f, 'Vendor Phone'));
                [$companyId, $companiesNew] = $this->resolveCompany(
                    $pdo,
                    $companyCache,
                    $companiesNew,
                    $this->str($this->cell($f, 'Supplier Name')),
                    $vendorPhone
                );

                $desc = $this->str($this->cell($u, 'Description')) ?? $this->str($this->cell($f, 'Description'));
                $video = $this->str($this->cell($u, 'Video URL', 'Youtube Link'))
                    ?? $this->str($this->cell($f, 'Video URL', 'Youtube Link'));
                $uploadTitle = $this->str($this->cell($u, 'Title', 'Lead'));
                $finalTitle = $this->str($this->cell($f, 'Title', 'Lead'));

                $insLot->execute([
                    $auctionId,
                    (int) $lotNo,
                    $companyId,
                    $uploadTitle,
                    $finalTitle,
                    $desc,
                    $video,
                    $this->str($this->cell($u, 'Code')),
                    $this->decimal($this->cell($u, 'Retail value', 'Retail Value')),
                    $this->decimal($this->cell($u, 'Appraised value', 'Appraised Value')),
                    $this->decimal($this->cell($u, 'Start bid', 'Start Bid')),
                    $this->decimal($this->cell($u, 'Min Est each', 'Min Est Each')),
                    $this->decimal($this->cell($u, 'Max Est each', 'Max Est Each')),
                    $this->decimal($this->cell($f, 'Price')),
                    $this->decimal($this->cell($f, 'Price Base')),
                    $this->decimal($this->cell($f, 'Price / carat')),
                    $this->str($this->cell($f, 'Img URL')),
                    $this->str($this->cell($f, 'Stock Number')),
                    $this->str($this->cell($f, 'Certificate Number')),
                    $this->str($this->cell($f, 'Certificate URL', 'Certificate Access Link')),
                    $vendorPhone,
                ]);
            }

        Db::commit();

        return [
            'auction_id' => $auctionId,
            'total_lots' => count($merged),
            'companies_total' => count($companyCache),
            'companies_new' => $companiesNew,
            'warnings' => $warnings,
        ];
    }

    /**
     * Standalone HiBid Final sheet workbook (no Upload Auction).
     * Title → title/final_title, Supplier Name → company, price fields from Final.
     *
     * @return array{auction_id:int,total_lots:int,companies_total:int,companies_new:int,warnings:list<string>}
     */
    private function importFinalOnly(
        PDO $pdo,
        int $auctionNo,
        string $originalName,
        string $destRel,
        Worksheet $finalSheet
    ): array {
        $rows = $this->sheetToAssoc($finalSheet);
        if ($rows === []) {
            throw new \InvalidArgumentException('No lots found in HiBid Final sheet');
        }

        $warnings = ['Imported Final sheet only (no Upload Auction) — retail/start bid fields empty'];
        Db::begin();
        $auctionId = $this->insertAuction($pdo, $auctionNo, $originalName, $destRel, count($rows));
        $companyCache = $this->loadCompanyCache($pdo);
        $companiesNew = 0;
        $insLot = $this->prepareLotInsert($pdo);

        foreach ($rows as $lotNo => $row) {
            $vendorPhone = $this->str($this->cell($row, 'Vendor Phone'));
            [$companyId, $companiesNew] = $this->resolveCompany(
                $pdo,
                $companyCache,
                $companiesNew,
                $this->str($this->cell($row, 'Supplier Name')),
                $vendorPhone
            );

            $title = $this->str($this->cell($row, 'Title', 'Lead'));
            $insLot->execute([
                $auctionId,
                (int) $lotNo,
                $companyId,
                $title,
                $title,
                $this->str($this->cell($row, 'Description')),
                $this->str($this->cell($row, 'Video URL', 'Youtube Link', 'YouTube Link')),
                null,
                null,
                null,
                null,
                null,
                null,
                $this->decimal($this->cell($row, 'Price')),
                $this->decimal($this->cell($row, 'Price Base')),
                $this->decimal($this->cell($row, 'Price / carat')),
                $this->str($this->cell($row, 'Img URL', 'Image URL')),
                $this->str($this->cell($row, 'Stock Number')),
                $this->str($this->cell($row, 'Certificate Number')),
                $this->str($this->cell($row, 'Certificate URL', 'Certificate Access Link')),
                $vendorPhone,
            ]);
        }

        Db::commit();

        return [
            'auction_id' => $auctionId,
            'total_lots' => count($rows),
            'companies_total' => count($companyCache),
            'companies_new' => $companiesNew,
            'warnings' => $warnings,
        ];
    }

    /**
     * Diamond / Lead workbook: single sheet, Lead → title, company left empty.
     *
     * @return array{auction_id:int,total_lots:int,companies_total:int,companies_new:int,warnings:list<string>}
     */
    private function importLeadWorkbook(
        PDO $pdo,
        int $auctionNo,
        string $originalName,
        string $destRel,
        Spreadsheet $spreadsheet
    ): array {
        $sheet = $this->findLeadSheet($spreadsheet);
        $rows = $this->sheetToAssoc($sheet);
        if ($rows === []) {
            throw new \InvalidArgumentException('No lots found in workbook (need a Lot column)');
        }

        $warnings = [];
        Db::begin();
        $auctionId = $this->insertAuction($pdo, $auctionNo, $originalName, $destRel, count($rows));
        $insLot = $this->prepareLotInsert($pdo);

        foreach ($rows as $lotNo => $row) {
            $title = $this->str($this->cell($row, 'Lead', 'Title'));
            if ($title === null) {
                $warnings[] = "Lot {$lotNo} has empty Lead/Title";
            }

            $insLot->execute([
                $auctionId,
                (int) $lotNo,
                null, // company empty — assign manually later
                $title,
                $title,
                $this->str($this->cell($row, 'Description')),
                $this->str($this->cell($row, 'Youtube Link', 'Video URL', 'YouTube Link')),
                $this->str($this->cell($row, 'Code')),
                $this->decimal($this->cell($row, 'Retail Value', 'Retail value')),
                $this->decimal($this->cell($row, 'Appraised Value', 'Appraised value')),
                $this->decimal($this->cell($row, 'Start Bid', 'Start bid')),
                $this->decimal($this->cell($row, 'Min Est Each', 'Min Est each')),
                $this->decimal($this->cell($row, 'Max Est Each', 'Max Est each')),
                null,
                null,
                null,
                $this->str($this->cell($row, 'Img URL', 'Image URL')),
                $this->str($this->cell($row, 'Stock Number')),
                $this->str($this->cell($row, 'Certificate Number')),
                $this->str($this->cell($row, 'Certificate Access Link', 'Certificate URL')),
                null,
            ]);
        }

        Db::commit();

        return [
            'auction_id' => $auctionId,
            'total_lots' => count($rows),
            'companies_total' => 0,
            'companies_new' => 0,
            'warnings' => $warnings,
        ];
    }

    private function insertAuction(PDO $pdo, int $auctionNo, string $originalName, string $destRel, int $totalLots): int
    {
        $insAuction = $pdo->prepare(
            'INSERT INTO auctions (auction_no, file_name, file_path, total_lots) VALUES (?, ?, ?, ?)'
        );
        $insAuction->execute([$auctionNo, $originalName, $destRel, $totalLots]);
        return (int) $pdo->lastInsertId();
    }

    private function prepareLotInsert(PDO $pdo): \PDOStatement
    {
        return $pdo->prepare(
            'INSERT INTO auction_lots (
                auction_id, lot_no, company_id, title, final_title, description, video_url,
                code, retail_value, appraised_value, start_bid, min_est_each, max_est_each,
                price, price_base, price_per_carat, img_url, stock_number, certificate_number, certificate_url, vendor_phone
            ) VALUES (
                ?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?
            )'
        );
    }

    private function hasSheet(Spreadsheet $spreadsheet, string $wanted): bool
    {
        try {
            $this->findSheet($spreadsheet, $wanted);
            return true;
        } catch (\InvalidArgumentException) {
            return false;
        }
    }

    private function findSheet(Spreadsheet $spreadsheet, string $wanted): Worksheet
    {
        $norm = static fn(string $s): string => preg_replace('/\s+/', ' ', strtolower(trim($s))) ?? '';
        $target = $norm($wanted);
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            if ($norm($sheet->getTitle()) === $target) {
                return $sheet;
            }
        }
        throw new \InvalidArgumentException("Sheet '{$wanted}' not found");
    }

    /**
     * Find HiBid Final sheet by name or by Final-style headers
     * (Lot + Supplier Name / Price Base).
     */
    private function findFinalSheet(Spreadsheet $spreadsheet): ?Worksheet
    {
        foreach (['HiBid Final sheet', 'Final sheet', 'Hibid Final sheet'] as $name) {
            try {
                $sheet = $this->findSheet($spreadsheet, $name);
                $headers = $this->headerMap($sheet);
                if (isset($headers['lot'])) {
                    return $sheet;
                }
            } catch (\InvalidArgumentException) {
                // try next / header scan
            }
        }

        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $headers = $this->headerMap($sheet);
            if (!isset($headers['lot'])) {
                continue;
            }
            // Final sheet markers (not diamond Lead workbook)
            if (
                isset($headers['supplier name'])
                || isset($headers['price base'])
                || (isset($headers['price']) && isset($headers['certificate number']) && !isset($headers['lead']))
            ) {
                return $sheet;
            }
        }

        return null;
    }

    /** Prefer a sheet that has Lot + Lead (diamond) or Title. */
    private function findLeadSheet(Spreadsheet $spreadsheet): Worksheet
    {
        $best = null;
        foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
            $headers = $this->headerMap($sheet);
            if (!isset($headers['lot'])) {
                continue;
            }
            if (isset($headers['lead'])) {
                return $sheet;
            }
            if (isset($headers['title']) && !isset($headers['supplier name'])) {
                $best ??= $sheet;
            }
        }
        if ($best !== null) {
            return $best;
        }
        throw new \InvalidArgumentException(
            "Unsupported workbook. Need HiBid Final sheet, classic HiBid sheets, or Lot + Lead columns."
        );
    }

    /**
     * @param array<string, int> $companyCache
     * @return array{0:?int,1:int} [companyId, companiesNew]
     */
    private function resolveCompany(
        PDO $pdo,
        array &$companyCache,
        int $companiesNew,
        ?string $supplier,
        ?string $vendorPhone
    ): array {
        if ($supplier === null) {
            return [null, $companiesNew];
        }
        $key = mb_strtolower($supplier);
        if (!isset($companyCache[$key])) {
            $c = $pdo->prepare('INSERT INTO companies (name, phone) VALUES (?, ?)');
            $c->execute([$supplier, $vendorPhone]);
            $companyCache[$key] = (int) $pdo->lastInsertId();
            $companiesNew++;
        } elseif ($vendorPhone !== null) {
            $pdo->prepare('UPDATE companies SET phone = COALESCE(NULLIF(phone, \'\'), ?) WHERE id = ?')
                ->execute([$vendorPhone, $companyCache[$key]]);
        }
        return [$companyCache[$key], $companiesNew];
    }

    /** @return array<string, int> lowercase header → column index */
    private function headerMap(Worksheet $sheet): array
    {
        $rows = $sheet->toArray(null, true, true, false);
        if ($rows === []) {
            return [];
        }
        $map = [];
        foreach ($rows[0] as $idx => $h) {
            $key = strtolower(trim((string) $h));
            if ($key !== '') {
                $map[$key] = (int) $idx;
            }
        }
        return $map;
    }

    /** @return array<int, array<string, mixed>> */
    private function sheetToAssoc(Worksheet $sheet): array
    {
        $rows = $sheet->toArray(null, true, true, false);
        if ($rows === []) {
            return [];
        }
        $headers = array_map(static function ($h) {
            return trim((string) $h);
        }, $rows[0]);
        $out = [];
        for ($i = 1, $n = count($rows); $i < $n; $i++) {
            $row = $rows[$i];
            $assoc = [];
            foreach ($headers as $idx => $header) {
                if ($header === '') {
                    continue;
                }
                $assoc[$header] = $row[$idx] ?? null;
            }
            $lotRaw = $this->cell($assoc, 'Lot');
            if ($lotRaw === null || $lotRaw === '') {
                continue;
            }
            $lot = (int) $lotRaw;
            if ($lot <= 0) {
                continue;
            }
            $out[$lot] = $assoc;
        }
        return $out;
    }

    /** Case-insensitive first matching column. */
    private function cell(array $row, string ...$names): mixed
    {
        foreach ($names as $name) {
            if (array_key_exists($name, $row)) {
                return $row[$name];
            }
        }
        $lower = [];
        foreach ($row as $k => $v) {
            $lower[strtolower(trim((string) $k))] = $v;
        }
        foreach ($names as $name) {
            $key = strtolower($name);
            if (array_key_exists($key, $lower)) {
                return $lower[$key];
            }
        }
        return null;
    }

    /** @return array<string, int> */
    private function loadCompanyCache(PDO $pdo): array
    {
        $cache = [];
        foreach ($pdo->query('SELECT id, name FROM companies') as $row) {
            $cache[mb_strtolower((string) $row['name'])] = (int) $row['id'];
        }
        return $cache;
    }

    private function str(mixed $v): ?string
    {
        if ($v === null) {
            return null;
        }
        if (is_float($v) || is_int($v)) {
            if (is_float($v) && floor($v) == $v) {
                $s = (string) (int) $v;
            } else {
                $s = rtrim(rtrim(sprintf('%.12F', (float) $v), '0'), '.');
            }
        } else {
            $s = trim((string) $v);
        }
        return $s === '' ? null : $s;
    }

    private function decimal(mixed $v): ?string
    {
        if ($v === null || $v === '') {
            return null;
        }
        if (!is_numeric($v)) {
            // "$5,280" style
            $clean = preg_replace('/[^0-9.\-]/', '', (string) $v);
            if ($clean === null || $clean === '' || !is_numeric($clean)) {
                return null;
            }
            $v = $clean;
        }
        return number_format((float) $v, 2, '.', '');
    }
}

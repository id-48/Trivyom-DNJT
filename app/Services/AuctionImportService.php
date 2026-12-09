<?php
declare(strict_types=1);

namespace App\Services;

use App\Core\Db;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

final class AuctionImportService
{
    /**
     * @return array{auction_id:int,total_lots:int,companies_total:int,companies_new:int,warnings:list<string>}
     */
    public function import(int $auctionNo, array $file): array
    {
        UploadGuard::assertXlsx($file);
        set_time_limit(300);

        $originalName = (string) $file['name'];
        $tmp = (string) $file['tmp_name'];
        $destRel = $auctionNo . '_' . date('Ymd-His') . '_' . bin2hex(random_bytes(4)) . '.xlsx';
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

            $reader = IOFactory::createReader('Xlsx');
            $reader->setReadDataOnly(true);
            $spreadsheet = $reader->load($destAbs);

            $finalSheet = $this->findSheet($spreadsheet, 'HiBid Final sheet');
            $uploadSheet = $this->findSheet($spreadsheet, 'Upload Auction');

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
            $insAuction = $pdo->prepare(
                'INSERT INTO auctions (auction_no, file_name, file_path, total_lots) VALUES (?, ?, ?, ?)'
            );
            $insAuction->execute([$auctionNo, $originalName, $destRel, count($merged)]);
            $auctionId = (int) $pdo->lastInsertId();

            $companyCache = $this->loadCompanyCache($pdo);
            $companiesNew = 0;

            $insertSql = 'INSERT INTO auction_lots (
                auction_id, lot_no, company_id, title, final_title, description, video_url,
                code, retail_value, appraised_value, start_bid, min_est_each, max_est_each,
                price, price_base, price_per_carat, img_url, stock_number, certificate_number, certificate_url, vendor_phone
            ) VALUES (
                ?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?
            )';
            $insLot = $pdo->prepare($insertSql);

            $batch = 0;
            foreach ($merged as $lotNo => $parts) {
                $f = $parts['final'] ?? [];
                $u = $parts['upload'] ?? [];

                $supplier = $this->str($f['Supplier Name'] ?? null);
                $vendorPhone = $this->str($f['Vendor Phone'] ?? null);
                $companyId = null;
                if ($supplier !== null) {
                    $key = mb_strtolower($supplier);
                    if (!isset($companyCache[$key])) {
                        $c = $pdo->prepare('INSERT INTO companies (name, phone) VALUES (?, ?)');
                        $c->execute([$supplier, $vendorPhone]);
                        $companyCache[$key] = (int) $pdo->lastInsertId();
                        $companiesNew++;
                    } else {
                        if ($vendorPhone !== null) {
                            $pdo->prepare('UPDATE companies SET phone = COALESCE(NULLIF(phone, \'\'), ?) WHERE id = ?')
                                ->execute([$vendorPhone, $companyCache[$key]]);
                        }
                    }
                    $companyId = $companyCache[$key];
                }

                $desc = $this->str($u['Description'] ?? null) ?? $this->str($f['Description'] ?? null);
                $video = $this->str($u['Video URL'] ?? null) ?? $this->str($f['Video URL'] ?? null);

                $insLot->execute([
                    $auctionId,
                    (int) $lotNo,
                    $companyId,
                    $this->str($u['Title'] ?? null),
                    $this->str($f['Title'] ?? null),
                    $desc,
                    $video,
                    $this->str($u['Code'] ?? null),
                    $this->decimal($u['Retail value'] ?? null),
                    $this->decimal($u['Appraised value'] ?? null),
                    $this->decimal($u['Start bid'] ?? null),
                    $this->decimal($u['Min Est each'] ?? null),
                    $this->decimal($u['Max Est each'] ?? null),
                    $this->decimal($f['Price'] ?? null),
                    $this->decimal($f['Price Base'] ?? null),
                    $this->decimal($f['Price / carat'] ?? null),
                    $this->str($f['Img URL'] ?? null),
                    $this->str($f['Stock Number'] ?? null),
                    $this->str($f['Certificate Number'] ?? null),
                    $this->str($f['Certificate URL'] ?? null),
                    $vendorPhone,
                ]);
                $batch++;
            }

            Db::commit();

            return [
                'auction_id' => $auctionId,
                'total_lots' => count($merged),
                'companies_total' => count($companyCache),
                'companies_new' => $companiesNew,
                'warnings' => $warnings,
            ];
        } catch (\Throwable $e) {
            Db::rollBack();
            if (is_file($destAbs)) {
                @unlink($destAbs);
            }
            throw $e;
        }
    }

    private function findSheet(\PhpOffice\PhpSpreadsheet\Spreadsheet $spreadsheet, string $wanted): Worksheet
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
            $lotRaw = $assoc['Lot'] ?? null;
            if ($lotRaw === null || $lotRaw === '') {
                continue;
            }
            $lot = (int) $lotRaw;
            $out[$lot] = $assoc;
        }
        return $out;
    }

    /** @return array<string, int> */
    private function loadCompanyCache(\PDO $pdo): array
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
            // Keep certificate/stock-like numbers as plain strings without scientific notation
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
            return null;
        }
        return number_format((float) $v, 2, '.', '');
    }
}

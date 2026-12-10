<?php
declare(strict_types=1);

namespace App\Services;

final class UploadGuard
{
    public static function assertXlsx(array $file, int $maxBytes = 20971520): void
    {
        self::assertUploadOk($file, $maxBytes);
        $name = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'xlsx') {
            throw new \InvalidArgumentException('Only .xlsx files are allowed.');
        }
        $tmp = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';
        $allowed = ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip', 'application/octet-stream'];
        if (!in_array($mime, $allowed, true)) {
            throw new \InvalidArgumentException('Invalid XLSX MIME type.');
        }
        $fh = fopen($tmp, 'rb');
        $magic = $fh ? (string) fread($fh, 2) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($magic !== 'PK') {
            throw new \InvalidArgumentException('Invalid XLSX file signature.');
        }
    }

    /** Auction workbook: .xlsx or .csv */
    public static function assertAuctionFile(array $file, int $maxBytes = 20971520): string
    {
        self::assertUploadOk($file, $maxBytes);
        $name = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if (!in_array($ext, ['xlsx', 'csv'], true)) {
            throw new \InvalidArgumentException('Only .xlsx or .csv files are allowed.');
        }
        $tmp = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';

        if ($ext === 'xlsx') {
            $allowed = [
                'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
                'application/zip',
                'application/octet-stream',
            ];
            if (!in_array($mime, $allowed, true)) {
                throw new \InvalidArgumentException('Invalid XLSX MIME type.');
            }
            $fh = fopen($tmp, 'rb');
            $magic = $fh ? (string) fread($fh, 2) : '';
            if ($fh) {
                fclose($fh);
            }
            if ($magic !== 'PK') {
                throw new \InvalidArgumentException('Invalid XLSX file signature.');
            }
            return 'xlsx';
        }

        $allowedCsv = [
            'text/csv',
            'text/plain',
            'application/csv',
            'application/vnd.ms-excel',
            'application/octet-stream',
        ];
        if (!in_array($mime, $allowedCsv, true)) {
            throw new \InvalidArgumentException('Invalid CSV MIME type.');
        }
        return 'csv';
    }

    public static function assertPdf(array $file, int $maxBytes = 10485760): void
    {
        self::assertUploadOk($file, $maxBytes);
        $name = (string) ($file['name'] ?? '');
        $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
        if ($ext !== 'pdf') {
            throw new \InvalidArgumentException('Only .pdf files are allowed.');
        }
        $tmp = (string) $file['tmp_name'];
        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $mime = $finfo->file($tmp) ?: '';
        if (!in_array($mime, ['application/pdf', 'application/octet-stream'], true)) {
            throw new \InvalidArgumentException('Invalid PDF MIME type.');
        }
        $fh = fopen($tmp, 'rb');
        $magic = $fh ? (string) fread($fh, 4) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($magic !== '%PDF') {
            throw new \InvalidArgumentException('Invalid PDF file signature.');
        }
    }

    private static function assertUploadOk(array $file, int $maxBytes): void
    {
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_OK) {
            throw new \InvalidArgumentException('Upload failed.');
        }
        $tmp = (string) ($file['tmp_name'] ?? '');
        if ($tmp === '' || !is_file($tmp)) {
            throw new \InvalidArgumentException('Invalid upload.');
        }
        $size = (int) ($file['size'] ?? 0);
        if ($size <= 0) {
            $size = (int) filesize($tmp);
        }
        if ($size > $maxBytes) {
            throw new \InvalidArgumentException('File is too large.');
        }
    }
}

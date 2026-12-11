<?php
declare(strict_types=1);

namespace Tests;

use App\Services\InvoicePdfParser;
use PHPUnit\Framework\TestCase;

final class InvoicePdfParserTest extends TestCase
{
    private function fixture(string $name): string
    {
        $redacted = dirname(__DIR__) . '/tests/fixtures/redacted/' . $name;
        if (is_file($redacted)) {
            return $redacted;
        }
        $attached = '/Users/id_48/.cursor/projects/Users-id-48-Documents-Node-js-Trivyom-DNJT/attachments/e418671c-33ed-4a0b-adbf-73e45f262dfe/' . $name;
        if (is_file($attached)) {
            return $attached;
        }
        $this->markTestSkipped('Fixture PDF not available: ' . $name);
    }

    public function testParsesUnpaidInvoice7000(): void
    {
        $parsed = (new InvoicePdfParser())->parse($this->fixture('Invoice_7000_155.pdf'));
        $this->assertSame(155, $parsed['sale_no']);
        $this->assertSame('2026-12-06', $parsed['auction_date']);
        $this->assertSame('7000', $parsed['bidcard_no']);
        $this->assertSame('Lynette Hill', $parsed['client_name']);
        $this->assertSame('unpaid', $parsed['status']);
        $this->assertSame('1083.75', $parsed['settlement_amount']);
        $this->assertSame('1083.75', $parsed['balance_amount']);
        $this->assertNull($parsed['receipts_total']);
        $this->assertNull($parsed['surcharge_total']);
        $this->assertSame('925.00', $parsed['lot_total']);
        $this->assertSame('138.75', $parsed['buyers_premium_total']);
        $this->assertSame('20.00', $parsed['charges_total']);
        $this->assertCount(2, $parsed['lots']);
        $this->assertSame(489, $parsed['lots'][0]['lot_no']);
        $this->assertSame('400.00', $parsed['lots'][0]['invoice_amount']);
        $this->assertSame(555, $parsed['lots'][1]['lot_no']);
        $this->assertSame('525.00', $parsed['lots'][1]['invoice_amount']);
        $this->assertSame([], $parsed['warnings']);
    }

    public function testParsesPaidInvoice7001(): void
    {
        $parsed = (new InvoicePdfParser())->parse($this->fixture('Invoice_7001_151.pdf'));
        $this->assertSame(151, $parsed['sale_no']);
        $this->assertSame('2026-12-02', $parsed['auction_date']);
        $this->assertSame('7001', $parsed['bidcard_no']);
        $this->assertSame('Sarah Young', $parsed['client_name']);
        $this->assertSame('paid', $parsed['status']);
        $this->assertSame('480.00', $parsed['settlement_amount']);
        $this->assertSame('0.00', $parsed['balance_amount']);
        $this->assertSame('192279-6412879', $parsed['hibid_invoice_no']);
        $this->assertSame('400.00', $parsed['lot_total']);
        $this->assertSame('60.00', $parsed['buyers_premium_total']);
        $this->assertSame('20.00', $parsed['charges_total']);
        $this->assertSame('494.40', $parsed['receipts_total']);
        $this->assertSame('14.40', $parsed['surcharge_total']);
        $this->assertCount(1, $parsed['lots']);
        $this->assertSame(422, $parsed['lots'][0]['lot_no']);
        $this->assertSame('400.00', $parsed['lots'][0]['invoice_amount']);
        $this->assertSame([], $parsed['warnings']);
    }

    public function testParsesPaidInvoice7002WithInlineLotTitle(): void
    {
        $parsed = (new InvoicePdfParser())->parse($this->fixture('Invoice_7002_148.pdf'));
        $this->assertSame(148, $parsed['sale_no']);
        $this->assertSame('7002', $parsed['bidcard_no']);
        $this->assertSame('Meredith Williams', $parsed['client_name']);
        $this->assertSame('paid', $parsed['status']);
        $this->assertSame('197.50', $parsed['lot_total']);
        $this->assertCount(2, $parsed['lots']);
        $this->assertSame(26, $parsed['lots'][0]['lot_no']);
        $this->assertSame('47.50', $parsed['lots'][0]['invoice_amount']);
        $this->assertSame(809, $parsed['lots'][1]['lot_no']);
        $this->assertSame('150.00', $parsed['lots'][1]['invoice_amount']);
        $this->assertSame([], $parsed['warnings']);
    }
}

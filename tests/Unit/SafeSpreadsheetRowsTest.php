<?php

declare(strict_types=1);

use Contexis\Events\Shared\Infrastructure\Spreadsheet\SafeSpreadsheetRows;
use Shuchkin\SimpleXLSXGen;

test('exported worksheets preserve untrusted text without creating formulas or hyperlinks', function () {
    $rows = [
        ['Name', 'Form value', 'Amount', 'Date', 'Leading zero'],
        ['<f>1+1</f>', '=1+1', '25.00', '2026-03-12', '00123'],
        ['<a href="https://example.test">Link</a>', '@formula', 42, null, 'Grüße & mehr'],
    ];
    $secondRows = [['<f>2+2</f>', '+SUM(1,1)', "Text\nwith <f>3+3</f>"]];
    $path = tempnam(sys_get_temp_dir(), 'ctx-xlsx-test-');
    expect($path)->not->toBeFalse();

    try {
        $xlsx = SimpleXLSXGen::fromArray(SafeSpreadsheetRows::forXlsx($rows), 'Bookings');
        $xlsx->addSheet(SafeSpreadsheetRows::forXlsx($secondRows), 'Attendees');
        $xlsx->saveAs($path);
        $zip = new ZipArchive();
        expect($zip->open($path))->toBeTrue();
        $strings = $zip->getFromName('xl/sharedStrings.xml');
        expect($strings)->toBeString();
        $sharedXml = new DOMDocument();
        expect($sharedXml->loadXML($strings))->toBeTrue();
        $text = $sharedXml->textContent;
        expect($text)->toContain('<f>1+1</f>', '=1+1', '<a href="https://example.test">Link</a>', '@formula', '00123', 'Grüße & mehr', '<f>2+2</f>', '+SUM(1,1)', "Text\nwith <f>3+3</f>");

        foreach (['xl/worksheets/sheet1.xml', 'xl/worksheets/sheet2.xml'] as $entry) {
            $content = $zip->getFromName($entry);
            expect($content)->toBeString();
            $xml = new DOMDocument();
            expect($xml->loadXML($content))->toBeTrue();
            $xpath = new DOMXPath($xml);
            expect($xpath->query('//*[local-name()="f"]')->length)->toBe(0)
                ->and($xpath->query('//*[local-name()="hyperlink"]')->length)->toBe(0);
        }
        $first = new DOMDocument();
        $first->loadXML($zip->getFromName('xl/worksheets/sheet1.xml'));
        $xpath = new DOMXPath($first);
        expect($xpath->query('//*[local-name()="c" and @r="C2"]/*[local-name()="v"]')->item(0)->textContent)->toBe('25.00')
            ->and($xpath->query('//*[local-name()="c" and @r="D2"]/*[local-name()="v"]')->item(0)->textContent)->toBeNumeric();
        $zip->close();
    } finally {
        unlink($path);
    }
});

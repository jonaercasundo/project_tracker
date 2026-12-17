<?php

namespace App\Services;

use Illuminate\Database\Query\Builder;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use RuntimeException;
use XMLWriter;
use ZipArchive;

class MmcReceivedDocsExport
{
    /** @param array<string, string> $columns */
    public function write(Builder $records, array $columns, int $trackerProjectId): void
    {
        $sheetPath = tempnam(sys_get_temp_dir(), 'received-sheet-');
        $workbookPath = tempnam(sys_get_temp_dir(), 'received-xlsx-');
        if ($sheetPath === false || $workbookPath === false) {
            throw new RuntimeException('Unable to create a temporary received docs workbook.');
        }

        try {
            $this->writeSheet($sheetPath, $records, $columns, $trackerProjectId);
            $archive = new ZipArchive;
            if ($archive->open($workbookPath, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
                throw new RuntimeException('Unable to open the received docs workbook.');
            }

            try {
                $archive->addFromString('[Content_Types].xml', '<?xml version="1.0" encoding="UTF-8"?><Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types"><Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/><Default Extension="xml" ContentType="application/xml"/><Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/><Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/></Types>');
                $archive->addFromString('_rels/.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/></Relationships>');
                $archive->addFromString('xl/workbook.xml', '<?xml version="1.0" encoding="UTF-8"?><workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"><sheets><sheet name="Received docs" sheetId="1" r:id="rId1"/></sheets></workbook>');
                $archive->addFromString('xl/_rels/workbook.xml.rels', '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"><Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/></Relationships>');
                $archive->addFile($sheetPath, 'xl/worksheets/sheet1.xml');
            } finally {
                $archive->close();
            }

            readfile($workbookPath);
        } finally {
            unlink($sheetPath);
            unlink($workbookPath);
        }
    }

    /** @param array<string, string> $columns */
    private function writeSheet(string $path, Builder $records, array $columns, int $trackerProjectId): void
    {
        $xml = new XMLWriter;
        if (! $xml->openUri($path)) {
            throw new RuntimeException('Unable to write the received docs worksheet.');
        }

        $xml->startDocument('1.0', 'UTF-8');
        $xml->startElementNs(null, 'worksheet', 'http://schemas.openxmlformats.org/spreadsheetml/2006/main');
        $xml->startElement('sheetViews');
        $xml->startElement('sheetView');
        $xml->writeAttribute('workbookViewId', '0');
        $xml->startElement('pane');
        $xml->writeAttribute('ySplit', '1');
        $xml->writeAttribute('topLeftCell', 'A2');
        $xml->writeAttribute('activePane', 'bottomLeft');
        $xml->writeAttribute('state', 'frozen');
        $xml->endElement();
        $xml->endElement();
        $xml->endElement();
        $xml->startElement('sheetData');
        $this->writeRow($xml, 1, array_values($columns));

        $rowNumber = 2;
        $records->orderBy('id')->chunkById(250, function ($chunk) use ($xml, $columns, $trackerProjectId, &$rowNumber): void {
            foreach ($chunk as $record) {
                $values = [];
                foreach (array_keys($columns) as $column) {
                    $values[] = match ($column) {
                        'project_id' => $trackerProjectId,
                        'updated_at' => $record->source_updated_at,
                        default => $record->{$column},
                    };
                }
                $this->writeRow($xml, $rowNumber++, $values);
            }
            $xml->flush();
        });

        $xml->endElement();
        $xml->startElement('autoFilter');
        $xml->writeAttribute('ref', 'A1:'.Coordinate::stringFromColumnIndex(count($columns)).max(1, $rowNumber - 1));
        $xml->endElement();
        $xml->endElement();
        $xml->endDocument();
        $xml->flush();
    }

    /** @param array<int, mixed> $values */
    private function writeRow(XMLWriter $xml, int $rowNumber, array $values): void
    {
        $xml->startElement('row');
        $xml->writeAttribute('r', (string) $rowNumber);
        foreach ($values as $index => $value) {
            $xml->startElement('c');
            $xml->writeAttribute('r', Coordinate::stringFromColumnIndex($index + 1).$rowNumber);
            $xml->writeAttribute('t', 'inlineStr');
            $xml->startElement('is');
            $xml->startElement('t');
            $xml->writeAttribute('xml:space', 'preserve');
            $xml->text((string) ($value ?? ''));
            $xml->endElement();
            $xml->endElement();
            $xml->endElement();
        }
        $xml->endElement();
    }
}

<?php

namespace App\Services;

use App\Models\HrEmployee;
use Carbon\CarbonImmutable;
use DOMDocument;
use DOMElement;
use DOMXPath;
use RuntimeException;
use ZipArchive;

class HrNteWordBuilder
{
    /**
     * @param  list<array{date: string, time_in: ?string, time_out: ?string}>  $findings
     */
    public function build(
        HrEmployee $employee,
        array $findings,
        string $findingType,
        string $findingLabel,
        int $responseDays,
        CarbonImmutable $generatedOn,
        string $referenceNumber,
    ): string {
        $temporaryPath = tempnam(sys_get_temp_dir(), 'nte_');
        if ($temporaryPath === false) {
            throw new RuntimeException('A temporary NTE Word document could not be created.');
        }

        $archive = new ZipArchive;
        $archiveOpen = false;
        try {
            if (! copy(resource_path('views/hr/cases/nte-template.docx'), $temporaryPath)) {
                throw new RuntimeException('The NTE Word template could not be copied.');
            }
            if ($archive->open($temporaryPath) !== true) {
                throw new RuntimeException('The NTE Word template could not be opened.');
            }
            $archiveOpen = true;
            $documentXml = $archive->getFromName('word/document.xml');
            if ($documentXml === false) {
                throw new RuntimeException('The NTE Word template has no document body.');
            }
            $document = new DOMDocument('1.0', 'UTF-8');
            $document->preserveWhiteSpace = true;
            if (! $document->loadXML($documentXml, LIBXML_NONET)) {
                throw new RuntimeException('The NTE Word template body is invalid.');
            }
            $xpath = new DOMXPath($document);
            $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
            $tables = $xpath->query('/w:document/w:body/w:tbl');
            $detailsTable = $tables?->item(0);
            $incidentsTable = $tables?->item(1);
            if (! $detailsTable instanceof DOMElement || ! $incidentsTable instanceof DOMElement) {
                throw new RuntimeException('The NTE Word template tables are missing.');
            }

            $detailRows = $xpath->query('./w:tr', $detailsTable);
            $this->replaceText($xpath, $this->cell($xpath, $detailRows?->item(0), 2), $employee->full_name);
            $this->replaceText($xpath, $this->cell($xpath, $detailRows?->item(1), 2), implode(', ', $employee->positions()));
            $this->replaceText($xpath, $this->cell($xpath, $detailRows?->item(3), 2), $generatedOn->format('F d, Y'));
            $this->replaceText($xpath, $this->cell($xpath, $detailRows?->item(4), 2), 'NTE – '.$findingLabel);
            $this->replaceText($xpath, $this->cell($xpath, $detailRows?->item(5), 2), $referenceNumber);

            $rows = $xpath->query('./w:tr', $incidentsTable);
            $templateRow = $rows?->item(1)?->cloneNode(true);
            if (! $templateRow instanceof DOMElement) {
                throw new RuntimeException('The NTE Word template incident row is missing.');
            }
            for ($index = $rows->length - 1; $index >= 1; $index--) {
                $incidentsTable->removeChild($rows->item($index));
            }
            foreach ($findings as $finding) {
                $row = $templateRow->cloneNode(true);
                $this->replaceText($xpath, $this->cell($xpath, $row, 0), CarbonImmutable::parse($finding['date'])->format('F d, Y'));
                $time = $findingType === 'undertime' ? $finding['time_out'] : $finding['time_in'];
                $this->replaceText($xpath, $this->cell($xpath, $row, 1), $time
                    ? CarbonImmutable::parse($time)->format('g:i A') : 'No punch');
                $incidentsTable->appendChild($row);
            }
            if ($findingType === 'undertime') {
                $this->replaceText($xpath, $this->cell($xpath, $rows->item(0), 1), 'Time out');
            }

            $paragraphs = $xpath->query('/w:document/w:body/w:p');
            foreach ($paragraphs as $paragraph) {
                $text = trim($paragraph->textContent);
                if ($findingType !== 'tardiness') {
                    $category = strtolower($findingLabel);
                    if (str_starts_with($text, 'This notice is issued')) {
                        $this->replaceText($xpath, $paragraph, "This notice is issued to formally address your recent instances of {$category}, which are allegedly in violation of the company’s Attendance and Punctuality Policy.");
                    } elseif (str_starts_with($text, 'Based on our records')) {
                        $this->replaceText($xpath, $paragraph, "Based on our records, you have incurred {$category} on the following dates:");
                    } elseif (str_starts_with($text, 'Punctuality is important')) {
                        $this->replaceText($xpath, $paragraph, 'Regular attendance is important for a productive work environment, and team members are expected to follow their assigned schedules. While occasional issues are understandable, repeated attendance concerns can disrupt operations and impact performance.');
                    }
                }
                if ($responseDays !== 5 && str_starts_with($text, 'You are hereby required')) {
                    $this->replaceText($xpath, $paragraph, str_replace('five (5)', (string) $responseDays, $text));
                }
            }

            $updatedXml = $document->saveXML();
            if ($updatedXml === false || ! $archive->addFromString('word/document.xml', $updatedXml)) {
                throw new RuntimeException('The NTE Word document could not be generated.');
            }
            $archive->close();
            $archiveOpen = false;

            $contents = file_get_contents($temporaryPath);
            if ($contents === false) {
                throw new RuntimeException('The NTE Word document could not be read.');
            }

            return $contents;
        } finally {
            if ($archiveOpen) {
                $archive->close();
            }
            if (is_file($temporaryPath)) {
                unlink($temporaryPath);
            }
        }
    }

    private function cell(DOMXPath $xpath, ?\DOMNode $row, int $column): DOMElement
    {
        $cell = $row ? $xpath->query('./w:tc', $row)?->item($column) : null;
        if (! $cell instanceof DOMElement) {
            throw new RuntimeException('The NTE Word template cell is missing.');
        }

        return $cell;
    }

    private function replaceText(DOMXPath $xpath, DOMElement $element, string $text): void
    {
        $textNodes = $xpath->query('.//w:t', $element);
        if ($textNodes === false || $textNodes->length === 0) {
            throw new RuntimeException('The NTE Word template text is missing.');
        }
        foreach ($textNodes as $index => $textNode) {
            $textNode->nodeValue = $index === 0 ? $text : '';
        }
    }
}

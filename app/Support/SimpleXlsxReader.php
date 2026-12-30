<?php

namespace App\Support;

use RuntimeException;
use SimpleXMLElement;
use ZipArchive;

/**
 * Pembaca .xlsx ringan tanpa dependency eksternal.
 * Menggunakan ZipArchive jika tersedia, atau fallback pure-PHP ZIP + gzinflate
 * agar tetap berjalan di lingkungan Windows/Laragon tanpa ekstensi ext-zip.
 */
class SimpleXlsxReader
{
    /**
     * Baca baris-baris dari worksheet pertama file .xlsx sebagai array numerik berbasis 0.
     *
     * @return array<int, array<int, string|null>>
     */
    public function readFirstSheetRows(string $filePath): array
    {
        if (!is_file($filePath) || !is_readable($filePath)) {
            throw new RuntimeException('File .xlsx tidak ditemukan atau tidak dapat dibaca.');
        }

        $entries = $this->readZipEntries($filePath);

        $sharedStrings = [];
        if (isset($entries['xl/sharedStrings.xml'])) {
            $sharedStrings = $this->parseSharedStrings($entries['xl/sharedStrings.xml']);
        }

        $sheetPath = $this->resolveFirstSheetPath($entries);
        if (!isset($entries[$sheetPath])) {
            throw new RuntimeException("Worksheet '{$sheetPath}' tidak ditemukan di dalam arsip .xlsx.");
        }

        return $this->parseWorksheet($entries[$sheetPath], $sharedStrings);
    }

    /**
     * @param array<string, string> $entries
     */
    private function resolveFirstSheetPath(array $entries): string
    {
        if (isset($entries['xl/workbook.xml']) && isset($entries['xl/_rels/workbook.xml.rels'])) {
            $workbook = $this->loadXml($entries['xl/workbook.xml']);
            $rels = $this->loadXml($entries['xl/_rels/workbook.xml.rels']);

            $relMap = [];
            foreach ($rels->Relationship as $rel) {
                $id = (string) $rel['Id'];
                $target = ltrim(str_replace('\\', '/', (string) $rel['Target']), '/');
                if (!str_starts_with($target, 'xl/')) {
                    $target = 'xl/' . $target;
                }
                $relMap[$id] = $target;
            }

            $ns = $workbook->getNamespaces(true);
            $rNs = $ns['r'] ?? 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

            if (isset($workbook->sheets->sheet[0])) {
                $firstSheet = $workbook->sheets->sheet[0];
                $rid = (string) $firstSheet->attributes($rNs)['id'];
                if ($rid !== '' && isset($relMap[$rid])) {
                    return $relMap[$rid];
                }
            }
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /**
     * @return array<int, string>
     */
    private function parseSharedStrings(string $xmlContent): array
    {
        $xml = $this->loadXml($xmlContent);
        $strings = [];

        foreach ($xml->si as $si) {
            if (isset($si->t)) {
                $strings[] = (string) $si->t;
                continue;
            }

            $buffer = '';
            foreach ($si->r as $run) {
                $buffer .= (string) $run->t;
            }
            $strings[] = $buffer;
        }

        return $strings;
    }

    /**
     * @param array<int, string> $sharedStrings
     * @return array<int, array<int, string|null>>
     */
    private function parseWorksheet(string $xmlContent, array $sharedStrings): array
    {
        $xml = $this->loadXml($xmlContent);
        $rows = [];

        if (!isset($xml->sheetData->row)) {
            return $rows;
        }

        foreach ($xml->sheetData->row as $rowNode) {
            $rowValues = [];
            $maxCol = -1;

            foreach ($rowNode->c as $cell) {
                $ref = (string) $cell['r'];
                $colIndex = $this->columnRefToIndex($ref);
                if ($colIndex === null) {
                    $colIndex = $maxCol + 1;
                }

                $type = (string) $cell['t'];
                $value = null;

                if ($type === 's') {
                    $strIndex = (int) ($cell->v ?? -1);
                    $value = $sharedStrings[$strIndex] ?? '';
                } elseif ($type === 'inlineStr') {
                    if (isset($cell->is->t)) {
                        $value = (string) $cell->is->t;
                    } else {
                        $buffer = '';
                        foreach ($cell->is->r as $run) {
                            $buffer .= (string) $run->t;
                        }
                        $value = $buffer;
                    }
                } elseif ($type === 'b') {
                    $value = ((string) ($cell->v ?? '0')) === '1' ? '1' : '0';
                } elseif (isset($cell->v)) {
                    $value = (string) $cell->v;
                }

                $rowValues[$colIndex] = $value;
                if ($colIndex > $maxCol) {
                    $maxCol = $colIndex;
                }
            }

            if ($maxCol >= 0) {
                $dense = [];
                for ($i = 0; $i <= $maxCol; $i++) {
                    $dense[$i] = $rowValues[$i] ?? null;
                }
                $rows[] = $dense;
            } else {
                $rows[] = [];
            }
        }

        return $rows;
    }

    private function columnRefToIndex(string $cellRef): ?int
    {
        if (!preg_match('/^([A-Z]+)\d+$/i', $cellRef, $matches)) {
            return null;
        }

        $letters = strtoupper($matches[1]);
        $index = 0;
        $length = strlen($letters);

        for ($i = 0; $i < $length; $i++) {
            $index = ($index * 26) + (ord($letters[$i]) - ord('A') + 1);
        }

        return $index - 1;
    }

    private function loadXml(string $content): SimpleXMLElement
    {
        $prev = libxml_use_internal_errors(true);
        $xml = simplexml_load_string($content, SimpleXMLElement::class, LIBXML_NONET | LIBXML_NOCDATA);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if ($xml === false) {
            throw new RuntimeException('Format XML di dalam file .xlsx tidak valid.');
        }

        return $xml;
    }

    /**
     * @return array<string, string>
     */
    private function readZipEntries(string $filePath): array
    {
        if (class_exists(ZipArchive::class)) {
            $zip = new ZipArchive();
            if ($zip->open($filePath) !== true) {
                throw new RuntimeException('Gagal membuka arsip .xlsx.');
            }

            $entries = [];
            for ($i = 0; $i < $zip->numFiles; $i++) {
                $name = $zip->getNameIndex($i);
                if ($name === false) {
                    continue;
                }
                $content = $zip->getFromIndex($i);
                if ($content !== false) {
                    $entries[str_replace('\\', '/', $name)] = $content;
                }
            }
            $zip->close();

            return $entries;
        }

        return $this->readZipEntriesPurePhp($filePath);
    }

    /**
     * Parser ZIP berbasis central directory (mendukung compression method 0 & 8).
     *
     * @return array<string, string>
     */
    private function readZipEntriesPurePhp(string $filePath): array
    {
        $data = file_get_contents($filePath);
        if ($data === false) {
            throw new RuntimeException('Gagal membaca konten file .xlsx.');
        }

        $eocdPos = strrpos($data, "\x50\x4b\x05\x06");
        if ($eocdPos === false) {
            throw new RuntimeException('File bukan arsip .xlsx/ZIP yang valid.');
        }

        $eocd = unpack('vtotalEntries/VcdSize/VcdOffset', substr($data, $eocdPos + 10, 10));
        if (!$eocd) {
            throw new RuntimeException('Header akhir ZIP .xlsx tidak valid.');
        }

        $entries = [];
        $offset = $eocd['cdOffset'];

        for ($i = 0; $i < $eocd['totalEntries']; $i++) {
            if (substr($data, $offset, 4) !== "\x50\x4b\x01\x02") {
                break;
            }

            $header = unpack(
                'vversionMade/vversionNeed/vflags/vmethod/vmodTime/vmodDate/Vcrc/VcompSize/VuncompSize/vnameLen/vextraLen/vcommentLen/vdisk/vintAttr/VextAttr/VlocalOffset',
                substr($data, $offset + 4, 42)
            );

            $name = substr($data, $offset + 46, $header['nameLen']);
            $offset += 46 + $header['nameLen'] + $header['extraLen'] + $header['commentLen'];

            $localOffset = $header['localOffset'];
            if (substr($data, $localOffset, 4) !== "\x50\x4b\x03\x04") {
                continue;
            }

            $localHeader = unpack('vnameLen/vextraLen', substr($data, $localOffset + 26, 4));
            $dataStart = $localOffset + 30 + $localHeader['nameLen'] + $localHeader['extraLen'];
            $compressed = substr($data, $dataStart, $header['compSize']);

            if ($header['method'] === 0) {
                $content = $compressed;
            } elseif ($header['method'] === 8) {
                $content = gzinflate($compressed);
            } else {
                continue;
            }

            if ($content !== false) {
                $entries[str_replace('\\', '/', $name)] = $content;
            }
        }

        return $entries;
    }
}

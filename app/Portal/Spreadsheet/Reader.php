<?php

namespace App\Portal\Spreadsheet;

use RuntimeException;
use XMLReader;
use ZipArchive;

/**
 * Reads the first worksheet of an uploaded workbook into [headers, rows] without third-party packages.
 * The real format is detected from the file's bytes, never from its extension:
 *  - Office Open XML (.xlsx: a ZIP container)            → streamed with XMLReader
 *  - Delimited text (tab / comma / semicolon; UTF-8 or Windows-1256 Arabic), e.g. ".xls" exports
 *    that are really tab-separated text
 *  - HTML table or SpreadsheetML 2003 XML (other common "fake .xls" exports)
 * Legacy binary BIFF .xls is rejected with a clear message (save it as .xlsx first).
 */
class Reader
{
    public const MAX_ROWS = 200000;

    /** @return array{format:string, headers:array<int,string>, rows:array<int,array<int,mixed>>} */
    public static function read(string $path): array
    {
        $fh = fopen($path, 'rb');
        $head = $fh ? (string) fread($fh, 4096) : '';
        if ($fh) {
            fclose($fh);
        }
        if ($head === '') {
            throw new RuntimeException('The file is empty.');
        }
        if (str_starts_with($head, "PK\x03\x04")) {
            return ['format' => 'xlsx'] + self::xlsx($path);
        }
        if (str_starts_with($head, "\xD0\xCF\x11\xE0")) {
            throw new RuntimeException('This is a legacy binary Excel (.xls) file. Open it in Excel and save it as .xlsx, then upload again.');
        }
        $text = self::toUtf8((string) file_get_contents($path));
        $probe = ltrim(substr($text, 0, 2000));
        if (stripos($probe, 'urn:schemas-microsoft-com:office:spreadsheet') !== false || stripos($text, '<Workbook') !== false && stripos($text, '<Row') !== false) {
            return ['format' => 'spreadsheetml'] + self::spreadsheetMl($text);
        }
        if (stripos($probe, '<table') !== false || stripos($probe, '<html') !== false) {
            return ['format' => 'html'] + self::html($text);
        }

        return self::delimited($text);
    }

    public static function toUtf8(string $s): string
    {
        if (str_starts_with($s, "\xEF\xBB\xBF")) {
            $s = substr($s, 3);
        }
        if (str_starts_with($s, "\xFF\xFE") || str_starts_with($s, "\xFE\xFF")) {
            return (string) mb_convert_encoding($s, 'UTF-8', 'UTF-16');
        }
        if (mb_check_encoding($s, 'UTF-8')) {
            return $s;
        }
        $converted = @iconv('WINDOWS-1256', 'UTF-8//IGNORE', $s);

        return $converted !== false ? $converted : (string) mb_convert_encoding($s, 'UTF-8', 'ISO-8859-1');
    }

    protected static function delimited(string $text): array
    {
        $first = strtok($text, "\n") ?: '';
        $counts = ["\t" => substr_count($first, "\t"), ',' => substr_count($first, ','), ';' => substr_count($first, ';')];
        arsort($counts);
        $delim = array_key_first($counts);
        if ($counts[$delim] === 0) {
            throw new RuntimeException('Could not detect the columns in this file (no tab, comma or semicolon separators).');
        }
        $fh = fopen('php://temp', 'r+');
        fwrite($fh, $text);
        rewind($fh);
        $rows = [];
        while (($r = fgetcsv($fh, 0, $delim, '"', '')) !== false) {
            if ($r === [null]) {
                continue;
            }
            $rows[] = array_map(fn ($v) => is_string($v) ? trim($v) : $v, $r);
            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException('The file has more than '.self::MAX_ROWS.' rows.');
            }
        }
        fclose($fh);
        $headers = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);

        return ['format' => $delim === "\t" ? 'tsv' : 'csv', 'headers' => $headers, 'rows' => $rows];
    }

    protected static function xlsx(string $path): array
    {
        $zip = new ZipArchive;
        if ($zip->open($path) !== true) {
            throw new RuntimeException('The .xlsx file could not be opened.');
        }
        $shared = [];
        if (($xml = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
            $r = new XMLReader;
            $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT);
            $buf = null;
            while ($r->read()) {
                if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'si') {
                    $buf = '';
                } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 't' && $buf !== null) {
                    $buf .= $r->readString();
                } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'si') {
                    $shared[] = $buf;
                    $buf = null;
                }
            }
        }
        $dateStyles = self::dateStyles($zip->getFromName('xl/styles.xml') ?: '');
        $sheet = self::firstSheetPath($zip);
        $xml = $zip->getFromName($sheet);
        $zip->close();
        if ($xml === false) {
            throw new RuntimeException('The workbook has no readable worksheet.');
        }

        $r = new XMLReader;
        $r->XML($xml, null, LIBXML_NONET | LIBXML_COMPACT | LIBXML_PARSEHUGE);
        $rows = [];
        $row = null;
        while ($r->read()) {
            if ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'row') {
                $row = [];
            } elseif ($r->nodeType === XMLReader::ELEMENT && $r->localName === 'c' && $row !== null) {
                $ref = (string) $r->getAttribute('r');
                $type = (string) $r->getAttribute('t');
                $style = (int) $r->getAttribute('s');
                $col = self::colIndex(preg_replace('/\d+/', '', $ref));
                $value = null;
                if (! $r->isEmptyElement) {
                    $depth = $r->depth;
                    while ($r->read() && ! ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'c' && $r->depth === $depth)) {
                        if ($r->nodeType === XMLReader::ELEMENT && ($r->localName === 'v' || $r->localName === 't')) {
                            $value = ($value ?? '').$r->readString();
                        }
                    }
                }
                if ($value !== null) {
                    if ($type === 's') {
                        $value = $shared[(int) $value] ?? '';
                    } elseif ($type === 'b') {
                        $value = $value === '1';
                    } elseif ($type === '' || $type === 'n') {
                        $value = is_numeric($value) ? $value + 0 : $value;
                        if (is_numeric($value) && isset($dateStyles[$style])) {
                            $value = self::excelDate((float) $value);
                        }
                    }
                }
                $row[$col] = $value;
            } elseif ($r->nodeType === XMLReader::END_ELEMENT && $r->localName === 'row' && $row !== null) {
                if ($row) {
                    $max = max(array_keys($row));
                    $dense = [];
                    for ($i = 0; $i <= $max; $i++) {
                        $dense[] = $row[$i] ?? null;
                    }
                    $rows[] = $dense;
                }
                $row = null;
                if (count($rows) > self::MAX_ROWS) {
                    throw new RuntimeException('The file has more than '.self::MAX_ROWS.' rows.');
                }
            }
        }
        $headers = array_map(fn ($h) => trim((string) $h), array_shift($rows) ?? []);

        return ['headers' => $headers, 'rows' => $rows];
    }

    protected static function firstSheetPath(ZipArchive $zip): string
    {
        $wb = $zip->getFromName('xl/workbook.xml');
        $rels = $zip->getFromName('xl/_rels/workbook.xml.rels');
        if ($wb && $rels && preg_match('/<sheet\b[^>]*r:id="([^"]+)"/', $wb, $m)
            && preg_match('/<Relationship\b[^>]*Id="'.preg_quote($m[1], '/').'"[^>]*Target="([^"]+)"/', $rels, $t)) {
            $target = ltrim($t[1], '/');

            return str_starts_with($target, 'xl/') ? $target : 'xl/'.$target;
        }

        return 'xl/worksheets/sheet1.xml';
    }

    /** Style indexes whose number format is a date. */
    protected static function dateStyles(string $styles): array
    {
        if ($styles === '') {
            return [];
        }
        $custom = [];
        if (preg_match_all('/<numFmt\b[^>]*numFmtId="(\d+)"[^>]*formatCode="([^"]*)"/', $styles, $m, PREG_SET_ORDER)) {
            foreach ($m as $f) {
                $code = preg_replace('/"[^"]*"|\[[^\]]*\]/', '', html_entity_decode($f[2]));
                $custom[(int) $f[1]] = (bool) preg_match('/[dy]|m{3,}/i', $code) && ! preg_match('/^[#0.,\s%]+$/', $code);
            }
        }
        $out = [];
        if (preg_match('/<cellXfs\b[^>]*>(.*?)<\/cellXfs>/s', $styles, $xfs) && preg_match_all('/<xf\b[^>]*>/', $xfs[1], $xf)) {
            foreach ($xf[0] as $i => $tag) {
                $id = preg_match('/numFmtId="(\d+)"/', $tag, $n) ? (int) $n[1] : 0;
                if (($id >= 14 && $id <= 22) || ($id >= 45 && $id <= 47) || ($custom[$id] ?? false)) {
                    $out[$i] = true;
                }
            }
        }

        return $out;
    }

    public static function excelDate(float $serial): string
    {
        $days = (int) floor($serial);

        return gmdate('Y-m-d', ($days - 25569) * 86400);
    }

    protected static function colIndex(string $letters): int
    {
        $n = 0;
        foreach (str_split(strtoupper($letters)) as $ch) {
            $n = $n * 26 + (ord($ch) - 64);
        }

        return max(0, $n - 1);
    }

    protected static function html(string $text): array
    {
        $doc = new \DOMDocument;
        @$doc->loadHTML('<?xml encoding="UTF-8">'.$text, LIBXML_NONET);
        $rows = [];
        foreach ($doc->getElementsByTagName('tr') as $tr) {
            $cells = [];
            foreach ($tr->childNodes as $td) {
                if ($td instanceof \DOMElement && in_array(strtolower($td->tagName), ['td', 'th'], true)) {
                    $cells[] = trim($td->textContent);
                }
            }
            if ($cells) {
                $rows[] = $cells;
            }
        }
        $headers = array_shift($rows) ?? [];

        return ['headers' => $headers, 'rows' => $rows];
    }

    protected static function spreadsheetMl(string $text): array
    {
        $xml = @simplexml_load_string($text, 'SimpleXMLElement', LIBXML_NONET);
        if (! $xml) {
            throw new RuntimeException('The XML spreadsheet could not be read.');
        }
        $xml->registerXPathNamespace('ss', 'urn:schemas-microsoft-com:office:spreadsheet');
        $rows = [];
        foreach ($xml->xpath('//ss:Worksheet[1]//ss:Row') ?: [] as $row) {
            $cells = [];
            foreach ($row->children('urn:schemas-microsoft-com:office:spreadsheet') as $cell) {
                $attrs = $cell->attributes('urn:schemas-microsoft-com:office:spreadsheet');
                if (isset($attrs['Index'])) {
                    while (count($cells) < (int) $attrs['Index'] - 1) {
                        $cells[] = null;
                    }
                }
                $cells[] = trim((string) $cell->children('urn:schemas-microsoft-com:office:spreadsheet')->Data);
            }
            $rows[] = $cells;
        }
        $headers = array_shift($rows) ?? [];

        return ['headers' => $headers, 'rows' => $rows];
    }
}

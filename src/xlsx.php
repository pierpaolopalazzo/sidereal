<?php
declare(strict_types=1);
// .xlsx minimale senza librerie: un foglio. Supporta celle testo e celle DATA
// (numero seriale Excel + formato dd/mm/yyyy). Include anche un lettore per l'import.

function xlsx_col(int $n): string
{
    $s = '';
    while ($n > 0) { $n--; $s = chr(65 + $n % 26) . $s; $n = intdiv($n, 26); }
    return $s;
}
function xlsx_esc($s): string { return htmlspecialchars((string)$s, ENT_QUOTES | ENT_XML1, 'UTF-8'); }

/** Marca un valore come DATA (ISO YYYY-MM-DD) per la scrittura come data Excel. */
function xlsx_date(?string $iso): array { return ['__d' => $iso]; }

/** ISO -> seriale Excel (sistema 1900, base 1899-12-30, valido per date >= 1900-03-01). */
function xlsx_serial(string $iso): int
{
    $utc = new DateTimeZone('UTC');
    $d = new DateTimeImmutable(substr($iso, 0, 10) . ' 00:00:00', $utc);
    $base = new DateTimeImmutable('1899-12-30 00:00:00', $utc);
    return (int)round(($d->getTimestamp() - $base->getTimestamp()) / 86400);
}
/** Seriale Excel -> ISO. */
function xlsx_unserial(int $serial): string
{
    $base = new DateTimeImmutable('1899-12-30 00:00:00', new DateTimeZone('UTC'));
    return $base->modify("+$serial days")->format('Y-m-d');
}

/**
 * Costruisce l'.xlsx. Ogni cella è una stringa, oppure xlsx_date($iso) per una data.
 * @param array $headers  intestazioni; @param array $rows  righe (array di valori)
 */
function xlsx_build(array $headers, array $rows, string $sheetName = 'Foglio1'): string
{
    $sheet = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<worksheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main"><sheetData>';
    foreach (array_merge([$headers], $rows) as $ri => $row) {
        $r = $ri + 1;
        $sheet .= '<row r="' . $r . '">';
        $ci = 0;
        foreach ($row as $val) {
            $ci++;
            $ref = xlsx_col($ci) . $r;
            if (is_array($val) && array_key_exists('__d', $val)) {
                $iso = $val['__d'];
                $sheet .= ($iso !== null && $iso !== '')
                    ? '<c r="' . $ref . '" s="1"><v>' . xlsx_serial($iso) . '</v></c>'
                    : '<c r="' . $ref . '" s="1"/>';
            } else {
                $sheet .= '<c r="' . $ref . '" t="inlineStr"><is><t xml:space="preserve">'
                    . xlsx_esc($val) . '</t></is></c>';
            }
        }
        $sheet .= '</row>';
    }
    $sheet .= '</sheetData></worksheet>';

    $contentTypes = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Types xmlns="http://schemas.openxmlformats.org/package/2006/content-types">'
        . '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>'
        . '<Default Extension="xml" ContentType="application/xml"/>'
        . '<Override PartName="/xl/workbook.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet.main+xml"/>'
        . '<Override PartName="/xl/worksheets/sheet1.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.worksheet+xml"/>'
        . '<Override PartName="/xl/styles.xml" ContentType="application/vnd.openxmlformats-officedocument.spreadsheetml.styles+xml"/>'
        . '</Types>';
    $rels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/officeDocument" Target="xl/workbook.xml"/>'
        . '</Relationships>';
    $workbook = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<workbook xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships">'
        . '<sheets><sheet name="' . xlsx_esc($sheetName) . '" sheetId="1" r:id="rId1"/></sheets></workbook>';
    $wbRels = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">'
        . '<Relationship Id="rId1" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/worksheet" Target="worksheets/sheet1.xml"/>'
        . '<Relationship Id="rId2" Type="http://schemas.openxmlformats.org/officeDocument/2006/relationships/styles" Target="styles.xml"/>'
        . '</Relationships>';
    $styles = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>'
        . '<styleSheet xmlns="http://schemas.openxmlformats.org/spreadsheetml/2006/main">'
        . '<numFmts count="1"><numFmt numFmtId="164" formatCode="dd/mm/yyyy"/></numFmts>'
        . '<fonts count="1"><font><sz val="11"/><name val="Calibri"/><family val="2"/></font></fonts>'
        . '<fills count="2"><fill><patternFill patternType="none"/></fill><fill><patternFill patternType="gray125"/></fill></fills>'
        . '<borders count="1"><border/></borders>'
        . '<cellStyleXfs count="1"><xf numFmtId="0" fontId="0" fillId="0" borderId="0"/></cellStyleXfs>'
        . '<cellXfs count="2">'
        . '<xf numFmtId="0" fontId="0" fillId="0" borderId="0" xfId="0"/>'
        . '<xf numFmtId="164" fontId="0" fillId="0" borderId="0" xfId="0" applyNumberFormat="1"/>'
        . '</cellXfs>'
        . '<cellStyles count="1"><cellStyle name="Normal" xfId="0" builtinId="0"/></cellStyles>'
        . '</styleSheet>';

    $tmp = tempnam(sys_get_temp_dir(), 'xlsx');
    $zip = new ZipArchive();
    $zip->open($tmp, ZipArchive::OVERWRITE);
    $zip->addFromString('[Content_Types].xml', $contentTypes);
    $zip->addFromString('_rels/.rels', $rels);
    $zip->addFromString('xl/workbook.xml', $workbook);
    $zip->addFromString('xl/_rels/workbook.xml.rels', $wbRels);
    $zip->addFromString('xl/styles.xml', $styles);
    $zip->addFromString('xl/worksheets/sheet1.xml', $sheet);
    $zip->close();
    $data = (string)file_get_contents($tmp);
    @unlink($tmp);
    return $data;
}

function xlsx_download(string $filename, array $headers, array $rows, string $sheetName = 'Foglio1'): void
{
    $data = xlsx_build($headers, $rows, $sheetName);
    header('Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Content-Length: ' . strlen($data));
    echo $data;
}

/**
 * Legge il primo foglio di un .xlsx e ritorna le righe come array [colonna => valore].
 * Gestisce stringhe inline, stringhe condivise (file salvato da Excel) e numeri.
 * @return array<int, array<string,string>>  righe (indice 0 = intestazioni)
 */
function xlsx_read_rows(string $path): array
{
    $zip = new ZipArchive();
    if ($zip->open($path) !== true) return [];

    // Stringhe condivise (presenti se il file è stato risalvato da Excel)
    $shared = [];
    if (($ss = $zip->getFromName('xl/sharedStrings.xml')) !== false) {
        $dom = new DOMDocument();
        if (@$dom->loadXML($ss)) {
            foreach ($dom->getElementsByTagName('si') as $si) {
                $txt = '';
                foreach ($si->getElementsByTagName('t') as $t) $txt .= $t->textContent;
                $shared[] = $txt;
            }
        }
    }

    // Primo foglio
    $sheetXml = $zip->getFromName('xl/worksheets/sheet1.xml');
    if ($sheetXml === false) {
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $n = $zip->getNameIndex($i);
            if (preg_match('#^xl/worksheets/.*\.xml$#', $n)) { $sheetXml = $zip->getFromName($n); break; }
        }
    }
    $zip->close();
    if (!$sheetXml) return [];

    $dom = new DOMDocument();
    if (!@$dom->loadXML($sheetXml)) return [];

    $rows = [];
    foreach ($dom->getElementsByTagName('row') as $rowEl) {
        $cells = [];
        foreach ($rowEl->getElementsByTagName('c') as $c) {
            $col = preg_replace('/[0-9]+/', '', $c->getAttribute('r'));
            $t = $c->getAttribute('t');
            if ($t === 'inlineStr') {
                $tn = $c->getElementsByTagName('t')->item(0);
                $val = $tn ? $tn->textContent : '';
            } else {
                $v = $c->getElementsByTagName('v')->item(0);
                $raw = $v ? $v->textContent : '';
                $val = ($t === 's') ? ($shared[(int)$raw] ?? '') : $raw; // numero/str o indice condiviso
            }
            $cells[$col] = $val;
        }
        $rows[] = $cells;
    }
    return $rows;
}

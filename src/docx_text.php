<?php
declare(strict_types=1);

/**
 * Minimal .docx -> structured text extractor (no external libraries).
 * Returns ['paragraphs' => string[], 'tables' => int, 'chars' => int]
 */
function docx_read(string $file): array
{
    if (!is_file($file)) return ['paragraphs' => [], 'tables' => 0, 'chars' => 0, 'error' => 'file not found'];
    $zip = new ZipArchive();
    if ($zip->open($file) !== true) return ['paragraphs' => [], 'tables' => 0, 'chars' => 0, 'error' => 'cannot open archive'];

    $xml = $zip->getFromName('word/document.xml');
    $zip->close();
    if ($xml === false || $xml === '') return ['paragraphs' => [], 'tables' => 0, 'chars' => 0, 'error' => 'no document.xml'];

    $doc = new DOMDocument();
    $prev = libxml_use_internal_errors(true);
    $doc->loadXML($xml, LIBXML_NONET | LIBXML_NOENT | LIBXML_COMPACT);
    libxml_clear_errors();
    libxml_use_internal_errors($prev);
    if (!$doc->documentElement) return ['paragraphs' => [], 'tables' => 0, 'chars' => 0, 'error' => 'invalid xml'];

    $xp = new DOMXPath($doc);
    $xp->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');

    $tables = $xp->query('//w:tbl')->length;
    $paragraphs = [];
    foreach ($xp->query('//w:body/w:p') as $p) {
        $parts = [];
        $bold = 0;
        $words = 0;
        foreach ($xp->query('.//w:t', $p) as $t) {
            $parts[] = $t->nodeValue;
            $words += str_word_count((string)$t->nodeValue);
        }
        foreach ($xp->query('.//w:rPr/w:b', $p) as $b) { $bold++; }
        $text = trim(preg_replace('/\s+/u', ' ', implode('', $parts)));
        if ($text === '') continue;
        $style = '';
        $st = $xp->query('w:pPr/w:pStyle/@w:val', $p);
        if ($st->length) $style = (string)$st->item(0)->nodeValue;
        $paragraphs[] = [
            'text' => $text,
            'words' => $words > 0 ? $words : count(preg_split('/\s+/u', $text, -1, PREG_SPLIT_NO_EMPTY)),
            'style' => $style,
            'bold_runs' => $bold,
            'is_heading' => (bool)preg_match('/^(Heading|Title|Subtitle)/i', $style),
        ];
    }

    // table text (kept separately so tables do not distort prose statistics)
    $tableText = [];
    foreach ($xp->query('//w:tbl') as $tbl) {
        foreach ($xp->query('.//w:tr', $tbl) as $tr) {
            $cells = [];
            foreach ($xp->query('./w:tc', $tr) as $tc) {
                $cells[] = trim(preg_replace('/\s+/u', ' ', $tc->textContent));
            }
            $line = trim(implode(' | ', $cells));
            if ($line !== '' && $line !== '|') $tableText[] = $line;
        }
    }

    $chars = 0;
    foreach ($paragraphs as $p) $chars += mb_strlen($p['text']);

    return [
        'paragraphs' => $paragraphs,
        'table_lines' => $tableText,
        'tables' => $tables,
        'chars' => $chars,
        'error' => null,
    ];
}

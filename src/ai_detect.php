<?php
declare(strict_types=1);

/**
 * AI vs human writing detector — explainable, heuristic, no external API.
 *
 * The engine measures stylometric signals that reliably separate generated
 * prose from text written by a person:
 *   - burstiness of sentence lengths (humans are erratic, models are even)
 *   - vocabulary that models over-use (delve, moreover, tapestry ...)
 *   - connector / transition density
 *   - absence of contractions, first person and informal markers
 *   - flat punctuation palette and uniform paragraph lengths
 *
 * Each signal is scored 0..1 (1 = strongly machine-like) and weighted.
 * The weighted sum is the AI percentage; human = 100 - AI.
 */

require_once __DIR__ . '/docx_text.php';

const AD_SIGNALS = [
    'burstiness' => ['Burstiness', 'Sentence lengths vary like a human hand', 20],
    'vocabulary' => ['Model vocabulary', 'Density of words models over-use', 16],
    'formality'   => ['Sterile formality', 'No contractions, first person or informality', 15],
    'repetition'  => ['Phrase repetition', 'Recycled three-word phrases', 13],
    'connectors'  => ['Transition density', 'Moreover / furthermore / therefore stacking', 12],
    'uniformity'  => ['Paragraph uniformity', 'Paragraphs cut to the same length', 9],
    'punctuation' => ['Punctuation palette', 'Only commas and full stops', 8],
    'structure'   => ['Structural polish', 'Headings, bullets and tables everywhere', 7],
];

const AD_AI_WORDS = [
    'delve', 'delves', 'delving', 'moreover', 'furthermore', 'crucial', 'pivotal',
    'underscore', 'underscores', 'underscoring', 'tapestry', 'holistic', 'robust',
    'leverage', 'leveraging', 'seamless', 'seamlessly', 'comprehensive', 'multifaceted',
    'testament', 'navigate', 'navigating', 'foster', 'fostering', 'facilitate',
    'facilitating', 'intricate', 'nuanced', 'realm', 'embark', 'embarking', 'paradigm',
    'synergy', 'meticulous', 'meticulously', 'notably', 'additionally', 'consequently',
    'ultimately', 'vital', 'essential', 'significant', 'innovative', 'transformative',
    'cutting-edge', 'state-of-the-art', 'utilize', 'utilizing', 'myriad', 'plethora',
    'landscape', 'journey', 'profound', 'invaluable', 'unwavering', 'commendable',
    'demonstrates', 'exemplifies', 'encompasses', 'endeavor', 'endeavour', 'cultivate',
    'cultivating', 'bolster', 'bolstering', 'streamline', 'streamlining', 'elevate',
    'elevating', 'resonate', 'resonates', 'unlock', 'unlocking', 'empower', 'empowering',
];

const AD_AI_PHRASES = [
    'plays a vital role', 'plays a crucial role', 'a wide range of', 'in today\'s',
    'it is important to note', 'it is worth noting', 'in the realm of', 'a testament to',
    'not only', 'but also', 'serves as a', 'serves as an', 'furthermore', 'moreover',
    'in conclusion', 'overall', 'delve into', 'dive into', 'navigate the',
];

const AD_CONNECTORS = [
    'moreover', 'furthermore', 'additionally', 'however', 'therefore', 'thus',
    'consequently', 'hence', 'nevertheless', 'nonetheless', 'meanwhile', 'overall',
    'specifically', 'particularly', 'notably', 'similarly', 'conversely', 'subsequently',
    'firstly', 'secondly', 'thirdly', 'finally', 'in addition', 'as a result',
    'on the other hand', 'in conclusion', 'in summary', 'for instance', 'for example',
    'in other words', 'that said', 'to sum up',
];

function ad_clamp(float $v, float $min = 0.0, float $max = 1.0): float
{
    return max($min, min($max, $v));
}

/** Words in order, lower-cased, punctuation stripped. */
function ad_words(string $text): array
{
    if (!preg_match_all("/[A-Za-z][A-Za-z'\-]*/", $text, $m)) return [];
    return array_map('strtolower', $m[0]);
}

/** Split prose into sentences. */
function ad_sentences(string $text): array
{
    $text = trim($text);
    if ($text === '') return [];
    $parts = preg_split('/(?<=[.!?])\s+(?=["(]?[A-Z0-9])/u', $text);
    $out = [];
    foreach ($parts as $s) {
        $s = trim($s);
        if ($s !== '' && str_word_count($s) > 0) $out[] = $s;
    }
    return $out;
}

function ad_cv(array $values): float
{
    $n = count($values);
    if ($n < 2) return 0.0;
    $mean = array_sum($values) / $n;
    if ($mean <= 0) return 0.0;
    $var = 0.0;
    foreach ($values as $v) $var += ($v - $mean) ** 2;
    return sqrt($var / $n) / $mean;
}

/** Repeated-trigram ratio (0..1). */
function ad_trigram_repeat(array $words): float
{
    $n = count($words);
    if ($n < 6) return 0.0;
    $seen = [];
    $total = 0;
    for ($i = 0; $i + 2 < $n; $i++) {
        $key = $words[$i] . ' ' . $words[$i + 1] . ' ' . $words[$i + 2];
        $seen[$key] = ($seen[$key] ?? 0) + 1;
        $total++;
    }
    $repeated = 0;
    foreach ($seen as $count) if ($count > 1) $repeated += $count - 1;
    return $total > 0 ? $repeated / $total : 0.0;
}

function ad_punct_types(string $text): int
{
    $count = 0;
    foreach ([';', ':', '—', '–', '(', ')', '"', '…', '?', '!'] as $p) {
        if (str_contains($text, $p)) $count++;
    }
    return $count;
}

/**
 * Core measurement of a block of prose.
 * @return array<string,mixed>
 */
function ad_measure(string $prose, array $paragraphWordCounts = [], int $headings = 0, int $tables = 0, int $bullets = 0): array
{
    $words = ad_words($prose);
    $sentences = ad_sentences($prose);
    $nWords = count($words);
    $nSent = max(1, count($sentences));

    $sentLen = [];
    foreach ($sentences as $s) $sentLen[] = str_word_count($s);
    $avgSent = $sentLen ? array_sum($sentLen) / count($sentLen) : 0.0;
    $sentCv = ad_cv($sentLen);

    $lower = ' ' . mb_strtolower($prose) . ' ';
    $aiHits = 0;
    foreach ($words as $w) if (in_array($w, AD_AI_WORDS, true)) $aiHits++;
    foreach (AD_AI_PHRASES as $p) $aiHits += substr_count($lower, ' ' . $p . ' ');
    $connHits = 0;
    foreach (AD_CONNECTORS as $c) $connHits += substr_count($lower, ' ' . $c . ' ');

    preg_match_all("/\b(?:[A-Za-z]+'(?:t|re|ve|ll|d|m)|can't|won't|isn't|aren't|don't|doesn't|didn't|couldn't|wouldn't|shouldn't|haven't|hasn't|hadn't)\b/i", $prose, $cm);
    $contractions = count($cm[0]);
    preg_match_all('/\b(I|me|my|mine|myself|we|us|our|ours)\b/', $prose, $fm);
    $firstPerson = count($fm[0]);
    preg_match_all('/\b(really|very|quite|a lot|lots of|things|stuff|kind of|sort of|gonna|wanna|honestly|basically|actually|lol)\b/i', $prose, $im);
    $informal = count($im[0]);

    $unique = count(array_unique($words));
    $ttr = $nWords > 0 ? $unique / $nWords : 0.0;
    $rep = ad_trigram_repeat($words);
    $punct = ad_punct_types($prose);
    $paraCv = ad_cv($paragraphWordCounts);
    $longWords = 0;
    foreach ($words as $w) if (mb_strlen($w) >= 8) $longWords++;

    $per100 = static fn(int $n): float => $nWords > 0 ? $n / $nWords * 100 : 0.0;

    return [
        'words' => $nWords,
        'sentences' => count($sentences),
        'avg_sentence' => round($avgSent, 2),
        'sentence_cv' => round($sentCv, 3),
        'ttr' => round($ttr, 3),
        'trigram_repeat' => round($rep, 3),
        'ai_hits' => $aiHits,
        'ai_per100' => round($per100($aiHits), 2),
        'connectors' => $connHits,
        'conn_per100' => round($per100($connHits), 2),
        'contractions' => $contractions,
        'first_person' => $firstPerson,
        'informal' => $informal,
        'punct_types' => $punct,
        'para_cv' => round($paraCv, 3),
        'long_word_pct' => round($per100($longWords), 2),
        'headings' => $headings,
        'tables' => $tables,
        'bullets' => $bullets,
    ];
}

/**
 * Score measurements 0..100. Returns [score, signals].
 */
function ad_score(array $m): array
{
    $w = $m['words'];
    $vals = [];
    $details = [];

    // 1. Burstiness: humans swing between short and long sentences.
    $vals['burstiness'] = ad_clamp((0.60 - $m['sentence_cv']) / 0.30);
    $details['burstiness'] = sprintf('sentence CV %.2f · avg %.1f words', $m['sentence_cv'], $m['avg_sentence']);

    // 2. Model vocabulary.
    $vals['vocabulary'] = ad_clamp(($m['ai_per100'] - 0.20) / 1.60);
    $details['vocabulary'] = sprintf('%d hits · %.1f per 100 words', $m['ai_hits'], $m['ai_per100']);

    // 3. Formality: contractions / first person / informal markers.
    $contrastless = ad_clamp(1 - ($w > 0 ? $m['contractions'] / $w * 100 : 0) / 1.2);
    $noFirst = ad_clamp(1 - ($w > 0 ? $m['first_person'] / $w * 100 : 0) / 1.5);
    $noInformal = $m['informal'] === 0 ? 1.0 : ad_clamp(1 - $m['informal'] / 4);
    $vals['formality'] = 0.45 * $contrastless + 0.30 * $noFirst + 0.25 * $noInformal;
    $details['formality'] = sprintf('%d contractions · %d first-person · %d informal', $m['contractions'], $m['first_person'], $m['informal']);

    // 4. Phrase repetition.
    $vals['repetition'] = ad_clamp(($m['trigram_repeat'] - 0.015) / 0.16);
    $details['repetition'] = sprintf('%.1f%% repeated trigrams · TTR %.2f', $m['trigram_repeat'] * 100, $m['ttr']);

    // 5. Transition density.
    $vals['connectors'] = ad_clamp(($m['conn_per100'] - 0.50) / 2.20);
    $details['connectors'] = sprintf('%d connectors · %.1f per 100 words', $m['connectors'], $m['conn_per100']);

    // 6. Paragraph uniformity.
    $vals['uniformity'] = ad_clamp((0.50 - $m['para_cv']) / 0.32);
    $details['uniformity'] = sprintf('paragraph CV %.2f', $m['para_cv']);

    // 7. Punctuation palette (fewer kinds = flatter, more machine-like).
    $vals['punctuation'] = ad_clamp(1 - $m['punct_types'] / 5);
    $details['punctuation'] = sprintf('%d expressive marks used', $m['punct_types']);

    // 8. Structural polish.
    $headingRatio = $w > 0 ? $m['headings'] / max(1, $m['headings'] + (int)ceil($w / 90)) : 0;
    $vals['structure'] = ad_clamp($headingRatio * 0.9 + ($m['tables'] > 0 ? 0.22 : 0) + ($m['bullets'] > 0 ? 0.18 : 0));
    $details['structure'] = sprintf('%d headings · %d tables · %d bullets', $m['headings'], $m['tables'], $m['bullets']);

    $score = 0.0;
    $signals = [];
    foreach (AD_SIGNALS as $key => [$label, $hint, $weight]) {
        $v = $vals[$key] ?? 0.0;
        $points = $v * $weight;
        $score += $points;
        $signals[] = [
            'key' => $key,
            'label' => $label,
            'hint' => $hint,
            'value' => round($v, 3),
            'weight' => $weight,
            'points' => round($points, 1),
            'detail' => $details[$key] ?? '',
        ];
    }
    return [round(ad_clamp($score, 0, 100), 1), $signals];
}

function ad_verdict(float $ai): array
{
    if ($ai >= 72) return ['AI-generated', 'ai', 'Reads as machine-generated prose'];
    if ($ai >= 58) return ['Likely AI', 'likely-ai', 'Strong machine fingerprints'];
    if ($ai >= 42) return ['Mixed', 'mixed', 'Human editing over generated text'];
    if ($ai >= 28) return ['Likely human', 'likely-human', 'Mostly human, lightly polished'];
    return ['Human-written', 'human', 'Natural rhythm and personal voice'];
}

function ad_title_from_file(string $file): string
{
    $base = pathinfo($file, PATHINFO_FILENAME);
    $base = preg_replace('/^\d+[_\-\s]*/', '', $base);
    $base = str_replace('_', ' ', $base);
    return trim($base) !== '' ? $base : $file;
}

/**
 * Analyze one .docx.
 */
function ad_analyze_docx(string $path): array
{
    $doc = docx_read($path);
    if (!empty($doc['error'])) {
        return ['file' => basename($path), 'error' => $doc['error']];
    }

    $proseParts = [];
    $paraCounts = [];
    $paragraphs = [];
    $headings = 0;
    $bullets = 0;

    foreach ($doc['paragraphs'] as $p) {
        $text = $p['text'];
        if ($p['is_heading']) { $headings++; continue; }
        if (preg_match('/^([•\-\x{2022}]|\d+[.)])\s+/u', $text)) $bullets++;
        if ($p['words'] < 6) continue;               // skip labels / contact lines
        $proseParts[] = $text;
        $paraCounts[] = $p['words'];
        $paragraphs[] = ['text' => $text, 'words' => $p['words']];
    }

    $prose = implode(' ', $proseParts);
    $m = ad_measure($prose, $paraCounts, $headings, (int)$doc['tables'], $bullets);
    [$score, $signals] = ad_score($m);

    $confidence = $m['words'] < 150 ? 'low' : ($m['words'] < 350 ? 'medium' : 'high');

    // Paragraph-level heat strip.
    $sourceCounts = $paraCounts;
    $paraOut = [];
    foreach ($paragraphs as $i => $p) {
        $localSent = ad_sentences($p['text']);
        $len = max(1, count($localSent));
        $localCv = ad_cv(array_map('str_word_count', $localSent));
        $localWords = ad_words($p['text']);
        $n = max(1, count($localWords));
        $hits = 0;
        foreach ($localWords as $word) if (in_array($word, AD_AI_WORDS, true)) $hits++;
        $lower = ' ' . mb_strtolower($p['text']) . ' ';
        $conn = 0;
        foreach (AD_CONNECTORS as $c) $conn += substr_count($lower, ' ' . $c . ' ');
        $contr = preg_match_all("/\b(?:[A-Za-z]+'(?:t|re|ve|ll|d|m))\b/i", $p['text']);
        $fp = preg_match_all('/\b(I|me|my|mine|we|us|our)\b/', $p['text']);

        $vocab = ad_clamp(($hits / $n * 100 - 0.2) / 1.8);
        $connS = ad_clamp(($conn / $n * 100 - 0.4) / 2.4);
        $burst = $len >= 3 ? ad_clamp((0.60 - $localCv) / 0.30) : 0.5;
        $formal = ($contr + $fp) === 0 ? 1.0 : ad_clamp(1 - ($contr + $fp) / 3);

        $localAi = 42 * $vocab + 26 * $connS + 18 * $burst + 14 * $formal;
        $localAi = ad_clamp($localAi * 0.75 + $score * 0.25, 0, 100);
        [$vLabel, $vKey] = ad_verdict($localAi);
        $paraOut[] = [
            'text' => $p['text'],
            'words' => $p['words'],
            'ai' => round($localAi),
            'band' => $vKey,
            'band_label' => $vLabel,
        ];
    }

    [$verdict, $verdictKey, $verdictNote] = ad_verdict($score);

    return [
        'file' => basename($path),
        'title' => ad_title_from_file($path),
        'error' => null,
        'words' => $m['words'],
        'chars' => (int)$doc['chars'],
        'tables' => (int)$doc['tables'],
        'paragraphs_count' => count($paragraphs),
        'ai' => $score,
        'human' => round(100 - $score, 1),
        'verdict' => $verdict,
        'verdict_key' => $verdictKey,
        'verdict_note' => $verdictNote,
        'confidence' => $confidence,
        'metrics' => $m,
        'signals' => $signals,
        'paragraphs' => $paraOut,
    ];
}

/* ------------------------------------------------------------------
 * Line-level analysis: open a document and mark every line
 * (paragraph or sentence) as AI-leaning or human-leaning, with
 * plain-English swaps for the words that give it away.
 * ------------------------------------------------------------------ */

const AD_SWAPS = [
    'delve' => 'dig into', 'delves' => 'digs into', 'delving' => 'digging into',
    'moreover' => 'also', 'furthermore' => 'also', 'crucial' => 'key', 'pivotal' => 'central',
    'underscore' => 'show', 'underscores' => 'shows', 'underscoring' => 'showing',
    'tapestry' => 'mix', 'holistic' => 'whole', 'robust' => 'strong',
    'leverage' => 'use', 'leveraging' => 'using', 'seamless' => 'smooth', 'seamlessly' => 'smoothly',
    'comprehensive' => 'full', 'multifaceted' => 'many-sided', 'testament' => 'proof',
    'navigate' => 'find a way through', 'navigating' => 'finding a way through',
    'foster' => 'build', 'fostering' => 'building', 'facilitate' => 'help', 'facilitating' => 'helping',
    'intricate' => 'complex', 'nuanced' => 'subtle', 'realm' => 'area',
    'embark' => 'start', 'embarking' => 'starting', 'paradigm' => 'model', 'synergy' => 'teamwork',
    'meticulous' => 'careful', 'meticulously' => 'carefully', 'notably' => 'especially',
    'additionally' => 'also', 'consequently' => 'so', 'ultimately' => 'in the end',
    'vital' => 'key', 'essential' => 'needed', 'significant' => 'big', 'innovative' => 'new',
    'transformative' => 'far-reaching', 'cutting-edge' => 'new', 'state-of-the-art' => 'new',
    'utilize' => 'use', 'utilizing' => 'using', 'myriad' => 'many', 'plethora' => 'plenty',
    'landscape' => 'field', 'journey' => 'path', 'profound' => 'deep', 'invaluable' => 'very useful',
    'unwavering' => 'steady', 'commendable' => 'praiseworthy', 'demonstrates' => 'shows',
    'exemplifies' => 'shows', 'encompasses' => 'covers', 'endeavor' => 'effort', 'endeavour' => 'effort',
    'cultivate' => 'grow', 'cultivating' => 'growing', 'bolster' => 'support', 'bolstering' => 'supporting',
    'streamline' => 'simplify', 'streamlining' => 'simplifying', 'elevate' => 'raise', 'elevating' => 'raising',
    'resonate' => 'connect', 'resonates' => 'connects', 'unlock' => 'open', 'unlocking' => 'opening',
    'empower' => 'enable', 'empowering' => 'enabling',
    'plays a vital role' => 'matters', 'plays a crucial role' => 'matters', 'a wide range of' => 'many',
    "in today's" => 'now', 'it is important to note' => 'note that', 'it is worth noting' => 'note that',
    'in the realm of' => 'in', 'a testament to' => 'proof of', 'serves as a' => 'is a', 'serves as an' => 'is an',
    'in conclusion' => 'to sum up', 'delve into' => 'dig into', 'dive into' => 'dig into',
];

/**
 * Find model-favoured words and phrases with character offsets.
 * @return list<array{word:string,start:int,len:int,alt:string,phrase:bool}>
 */
function ad_find_flags(string $text): array
{
    $flags = [];
    $taken = [];
    $lower = mb_strtolower($text);

    // Phrases first so single words inside them are not double-marked.
    foreach (AD_SWAPS as $needle => $alt) {
        if (!str_contains($needle, ' ')) continue;
        $off = 0;
        $len = mb_strlen($needle);
        while (($pos = mb_strpos($lower, $needle, $off)) !== false) {
            $flags[] = ['word' => mb_substr($text, $pos, $len), 'start' => $pos, 'len' => $len, 'alt' => $alt, 'phrase' => true];
            $taken[] = [$pos, $pos + $len];
            $off = $pos + $len;
        }
    }

    foreach (AD_SWAPS as $needle => $alt) {
        if (str_contains($needle, ' ')) continue;
        if (!preg_match_all('/\b' . preg_quote($needle, '/') . '\b/i', $text, $m, PREG_OFFSET_CAPTURE)) continue;
        foreach ($m[0] as [$word, $bytePos]) {
            $pos = mb_strlen(substr($text, 0, $bytePos));
            $len = mb_strlen($word);
            foreach ($taken as [$s, $e]) {
                if ($pos < $e && $pos + $len > $s) continue 2;
            }
            $flags[] = ['word' => $word, 'start' => $pos, 'len' => $len, 'alt' => $alt, 'phrase' => false];
        }
    }

    usort($flags, static fn(array $a, array $b): int => $a['start'] <=> $b['start']);
    return $flags;
}

/** Render text with flagged words wrapped in <mark> tooltips. */
function ad_mark_flags_html(string $text, array $flags): string
{
    $esc = static fn(string $s): string => htmlspecialchars($s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
    if (!$flags) return $esc($text);
    $out = '';
    $pos = 0;
    foreach ($flags as $f) {
        if ($f['start'] < $pos) continue;
        $out .= $esc(mb_substr($text, $pos, $f['start'] - $pos));
        $out .= '<mark class="ai-flag" title="Try: ' . $esc($f['alt']) . '">' . $esc($f['word']) . '</mark>';
        $pos = $f['start'] + $f['len'];
    }
    return $out . $esc(mb_substr($text, $pos));
}

/**
 * Score a single line or sentence (0..100 AI), stabilised with the document score.
 * @return array{ai:int,band:string,band_label:string,hits:int,connectors:int}
 */
function ad_score_line(string $text, float $docAi = 30.0): array
{
    $words = ad_words($text);
    $n = max(1, count($words));
    $sentences = ad_sentences($text);
    $lens = array_map('str_word_count', $sentences);
    $cv = count($lens) >= 3 ? ad_cv($lens) : 0.55;

    $hits = 0;
    foreach ($words as $w) if (in_array($w, AD_AI_WORDS, true)) $hits++;

    $lower = ' ' . mb_strtolower($text) . ' ';
    $conn = 0;
    foreach (AD_CONNECTORS as $c) $conn += substr_count($lower, ' ' . $c . ' ');

    $contr = (int)preg_match_all("/\b(?:[A-Za-z]+'(?:t|re|ve|ll|d|m))\b/i", $text);
    $fp = (int)preg_match_all('/\b(I|me|my|mine|we|us|our)\b/', $text);
    $punct = ad_punct_types($text);

    $vocab = ad_clamp(($hits / $n * 100 - 0.2) / 1.8);
    $connS = ad_clamp(($conn / $n * 100 - 0.4) / 2.4);
    $burst = ad_clamp((0.60 - $cv) / 0.30);
    $formal = ($contr + $fp) === 0 ? 1.0 : ad_clamp(1 - ($contr + $fp) / 3);
    $punctS = ad_clamp(1 - $punct / 5);

    $local = 40 * $vocab + 25 * $connS + 15 * $burst + 12 * $formal + 8 * $punctS;
    $ai = count($words) < 6 ? $docAi : ad_clamp($local * 0.72 + $docAi * 0.28, 0, 100);

    [$label, $key] = ad_verdict($ai);
    return ['ai' => (int)round($ai), 'band' => $key, 'band_label' => $label, 'hits' => $hits, 'connectors' => $conn];
}

/** Concrete, plain-English fixes for one line. */
function ad_line_hints(string $text, int $ai, array $flags): array
{
    $hints = [];
    $seen = [];
    foreach ($flags as $f) {
        $k = mb_strtolower($f['word']);
        if (isset($seen[$k])) continue;
        $seen[$k] = true;
        $hints[] = 'Swap “' . $f['word'] . '” → “' . $f['alt'] . '”';
        if (count($hints) >= 3) break;
    }
    $words = str_word_count($text);
    if ($ai >= 42 && $words > 24) $hints[] = 'Split this ' . $words . '-word line into two sentences';
    if ($ai >= 42 && !preg_match("/\b(?:[A-Za-z]+'(?:t|re|ve|ll|d|m))\b/", $text)) {
        $hints[] = 'Add a contraction or a first-person aside';
    }
    if ($ai >= 55) $hints[] = 'Rewrite this line in your own words — keep the fact, change the phrasing';
    return array_slice($hints, 0, 4);
}

/**
 * Full line-by-line view of one document.
 */
function ad_analyze_document(string $path): array
{
    $summary = ad_analyze_docx($path);
    if (!empty($summary['error'])) return $summary;

    $read = docx_read($path);
    $docAi = (float)$summary['ai'];
    $blocks = [];
    $aiLines = 0;
    $lineCount = 0;
    $vocab = [];
    $ln = 0;

    foreach ($read['paragraphs'] as $p) {
        $ln++;
        $text = $p['text'];

        if ($p['is_heading']) {
            $blocks[] = ['type' => 'heading', 'ln' => $ln, 'text' => $text, 'words' => $p['words'], 'ai' => null, 'band' => 'plain', 'band_label' => '', 'sentences' => [], 'flags' => [], 'hints' => []];
            continue;
        }
        if ($p['words'] < 6) {
            $blocks[] = ['type' => 'plain', 'ln' => $ln, 'text' => $text, 'words' => $p['words'], 'ai' => null, 'band' => 'plain', 'band_label' => '', 'sentences' => [], 'flags' => [], 'hints' => []];
            continue;
        }

        $score = ad_score_line($text, $docAi);
        $flags = ad_find_flags($text);
        foreach ($flags as $f) {
            $k = mb_strtolower($f['word']);
            $vocab[$k] = ($vocab[$k] ?? 0) + 1;
        }

        $sentences = [];
        $groups = [];
        $pending = '';
        foreach (ad_sentences($text) as $s) {
            $cur = $pending === '' ? $s : $pending . ' ' . $s;
            if (str_word_count($cur) < 5) { $pending = $cur; continue; }
            $groups[] = $cur;
            $pending = '';
        }
        if ($pending !== '') {
            if ($groups) $groups[count($groups) - 1] .= ' ' . $pending;
            else $groups[] = $pending;
        }

        foreach ($groups as $s) {
            if (str_word_count($s) < 5) {
                $sentences[] = ['text' => $s, 'ai' => null, 'band' => 'plain', 'flags' => ad_find_flags($s)];
                continue;
            }
            $ss = ad_score_line($s, $docAi);
            $sentences[] = ['text' => $s, 'ai' => $ss['ai'], 'band' => $ss['band'], 'flags' => ad_find_flags($s)];
        }

        $lineCount++;
        if ($score['ai'] >= 42) $aiLines++;

        $blocks[] = [
            'type' => 'para',
            'ln' => $ln,
            'text' => $text,
            'words' => $p['words'],
            'ai' => $score['ai'],
            'band' => $score['band'],
            'band_label' => $score['band_label'],
            'sentences' => $sentences,
            'flags' => $flags,
            'hints' => ad_line_hints($text, $score['ai'], $flags),
        ];
    }

    foreach ($read['table_lines'] as $t) {
        $ln++;
        $blocks[] = ['type' => 'table', 'ln' => $ln, 'text' => $t, 'words' => str_word_count($t), 'ai' => null, 'band' => 'plain', 'band_label' => '', 'sentences' => [], 'flags' => [], 'hints' => []];
    }

    arsort($vocab);

    return [
        'file' => $summary['file'],
        'title' => $summary['title'],
        'ai' => $summary['ai'],
        'human' => $summary['human'],
        'verdict' => $summary['verdict'],
        'verdict_key' => $summary['verdict_key'],
        'words' => $summary['words'],
        'confidence' => $summary['confidence'],
        'blocks' => $blocks,
        'ai_lines' => $aiLines,
        'line_count' => $lineCount,
        'vocab' => $vocab,
    ];
}

/**
 * Analyze every .docx in a directory plus a word-weighted overall verdict.
 */
function ad_analyze_dir(string $dir): array
{
    $files = glob(rtrim($dir, '/\\') . '/*.docx') ?: [];
    sort($files, SORT_NATURAL | SORT_FLAG_CASE);

    $docs = [];
    $totalWords = 0;
    $weighted = 0.0;
    $aiWords = 0.0;

    foreach ($files as $f) {
        $d = ad_analyze_docx($f);
        $docs[] = $d;
        if (!empty($d['error'])) continue;
        $w = max(1, (int)$d['words']);
        $totalWords += $w;
        $weighted += $d['ai'] * $w;
        $aiWords += $w * $d['ai'] / 100;
    }

    $overall = $totalWords > 0 ? round($weighted / $totalWords, 1) : 0.0;
    [$verdict, $verdictKey, $verdictNote] = ad_verdict($overall);

    return [
        'dir' => $dir,
        'docs' => $docs,
        'count' => count($docs),
        'words' => $totalWords,
        'ai' => $overall,
        'human' => round(100 - $overall, 1),
        'ai_words' => (int)round($aiWords),
        'human_words' => (int)round($totalWords - $aiWords),
        'verdict' => $verdict,
        'verdict_key' => $verdictKey,
        'verdict_note' => $verdictNote,
    ];
}

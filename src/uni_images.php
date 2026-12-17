<?php
declare(strict_types=1);

/* ---------- University photos (Google Images, Wikimedia fallback) ---------- */

/**
 * Best-effort university photos lookup. Returns up to $limit entries of
 * ['src', 'w', 'h', 'title', 'source'] for the given university name.
 *
 * Source priority:
 *   1. Google Images  (encrypted-tbn*.gstatic.com thumbnails, when Google
 *      serves a crawlable response — it is JS-rendered for most clients, so
 *      this is deliberately best-effort with a short timeout).
 *   2. Wikipedia / Wikimedia Commons public, keyless MediaWiki APIs:
 *        prop=pageimages -> article lead photo
 *        prop=images     -> further photos listed on the article
 *        prop=imageinfo  -> resolves File: titles to upload.wikimedia.org URLs
 *
 * A direct "Google Images" search link is always returned to the UI as well,
 * so the user can open the full Google image results for that university.
 * Results are cached in data/_cache/uni_photos/ for 7 days.
 */
function uni_photos(string $uni, int $limit = 5): array
{
    $uni = trim($uni);
    if ($uni === '' || $limit <= 0) return [];
    $cached = uni_photos_cache_load($uni);
    if ($cached !== null) return array_slice($cached, 0, $limit);
    $photos = uni_photos_fetch($uni, 8);
    // Never cache a transient failure — otherwise the UI shows "no photo" for 24h.
    if ($photos !== []) uni_photos_cache_save($uni, $photos);
    return array_slice($photos, 0, $limit);
}

function uni_photos_cache_path(string $uni): string
{
    return dirname(__DIR__) . '/data/_cache/uni_photos/' . md5(strtolower($uni)) . '.json';
}

function uni_photos_cache_load(string $uni): ?array
{
    $p = uni_photos_cache_path($uni);
    if (!is_file($p)) return null;
    $d = json_decode((string) file_get_contents($p), true);
    if (!is_array($d) || !isset($d['time']) || !is_array($d['photos'])) return null;
    if (time() - (int) $d['time'] > 604800) return null; // 7 days
    return $d['photos'];
}

function uni_photos_cache_save(string $uni, array $photos): void
{
    $p = uni_photos_cache_path($uni);
    @mkdir(dirname($p), 0777, true);
    @file_put_contents($p, json_encode(['time' => time(), 'photos' => $photos], JSON_UNESCAPED_SLASHES));
}

function uni_photos_fetch(string $uni, int $max): array
{
    $photos = [];

    // 1) Google Images thumbnails (best-effort, short timeout).
    foreach (uni_photos_google($uni, $max) as $ph) {
        if (count($photos) >= $max) break;
        $photos[] = $ph;
    }

    // 2) Fill up with Wikipedia / Wikimedia photos.
    if (count($photos) < $max) {
        $lead = uni_photos_lead($uni);
        // Logos / coats of arms make poor "university pictures" — skip them.
        if ($lead && uni_photos_is_photo($lead['src'], $lead['title'])) $photos[] = $lead;
    }
    if (count($photos) < $max) {
        foreach (uni_photos_article_photos($uni, $max - count($photos)) as $ph) $photos[] = $ph;
    }
    return array_slice($photos, 0, $max);
}

/**
 * Best-effort scrape of Google Images result thumbnails.
 *
 * Google renders image search with JavaScript for most clients, so a plain
 * HTTP response often contains no thumbnails. When a crawlable response is
 * returned, encrypted-tbn*.gstatic.com thumbnail URLs are extracted. Returns
 * [] otherwise; callers always have the Wikimedia fallback.
 */
function uni_photos_google(string $uni, int $max): array
{
    // Google Images now renders with JS for almost every client, so a plain
    // HTTP fetch practically never returns thumbnails. One very short attempt
    // keeps the "Google Images" path honest without delaying the UI; the
    // visible Google Images link in the card is the reliable way to see them.
    $html = uni_photos_api_raw('https://www.google.com/search?tbm=isch&q='
        . rawurlencode($uni . ' university campus'), 1);
    if ($html === '' || stripos($html, 'gstatic') === false) return [];

    $found = [];
    // Google embeds thumbnail URLs in HTML/JSON, sometimes with escaped slashes.
    if (preg_match_all('~https?://encrypted-tbn\d+\.gstatic\.com/images\?q=[^"\'<>\s\\\\]+~i', $html, $m)) {
        foreach ($m[0] as $src) {
            $src = str_replace(['\\u003d', '\\u0026', '\\/'], ['=', '&', '/'], $src);
            $src = html_entity_decode($src, ENT_QUOTES | ENT_HTML5);
            if (preg_match('~^https?://~i', $src) && !in_array($src, $found, true)) $found[] = $src;
        }
    }
    $out = [];
    foreach (array_slice($found, 0, $max) as $src) {
        $out[] = ['src' => $src, 'w' => 0, 'h' => 0, 'title' => $uni, 'source' => 'Google Images'];
    }
    return $out;
}

/** Raw HTTP GET with a browser-like UA; returns '' on any non-200/empty response. */
function uni_photos_api_raw(string $url, int $timeout = 10): string
{
    $ch = curl_init($url);
    if ($ch === false) return '';
    curl_setopt_array($ch, [
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => $timeout,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => true,
        CURLOPT_USERAGENT => 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/120.0.0.0 Safari/537.36',
        CURLOPT_HTTPHEADER => ['Accept-Language: en-US,en;q=0.9'],
    ]);
    $body = (string) curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
    curl_close($ch);
    return ($code === 200) ? $body : '';
}

/** Lead image from prop=pageimages, with Wikipedia REST summary fallback. */
function uni_photos_lead(string $uni): ?array
{
    $d = uni_photos_api('https://en.wikipedia.org/w/api.php?action=query&format=json'
        . '&titles=' . rawurlencode($uni) . '&redirects=1&prop=pageimages&pithumbsize=800');
    foreach (($d['query']['pages'] ?? []) as $p) {
        $t = (string) ($p['thumbnail']['source'] ?? '');
        if ($t !== '') {
            return ['src' => $t,
                    'w' => (int) ($p['thumbnail']['width'] ?? 0),
                    'h' => (int) ($p['thumbnail']['height'] ?? 0),
                    'title' => $uni, 'source' => 'Wikimedia'];
        }
    }
    // Action API is occasionally rate-limited (429). The REST summary endpoint
    // has separate limits and also exposes a lead thumbnail.
    $rest = uni_photos_api_raw('https://en.wikipedia.org/api/rest_v1/page/summary/'
        . rawurlencode(str_replace(' ', '_', $uni)), 3);
    if ($rest !== '') {
        $j = json_decode($rest, true);
        $t = (string) ($j['thumbnail']['source'] ?? '');
        if ($t !== '' && uni_photos_is_photo($t, $uni)) {
            return ['src' => $t, 'w' => 0, 'h' => 0, 'title' => $uni, 'source' => 'Wikimedia'];
        }
    }
    return null;
}

/** Resolve File: titles from prop=images to upload.wikimedia.org URLs. */
function uni_photos_article_photos(string $uni, int $max): array
{
    if ($max <= 0) return [];
    $files = [];
    $d = uni_photos_api('https://en.wikipedia.org/w/api.php?action=query&format=json'
        . '&titles=' . rawurlencode($uni) . '&redirects=1&prop=images&imlimit=20');
    foreach (($d['query']['pages'] ?? []) as $p) {
        foreach (($p['images'] ?? []) as $im) {
            $t = (string) ($im['title'] ?? '');
            if (strpos($t, 'File:') === 0 && !in_array($t, $files, true) && count($files) < $max) {
                $files[] = $t;
            }
        }
    }
    if ($files === []) return [];
    $d2 = uni_photos_api('https://en.wikipedia.org/w/api.php?action=query&format=json'
        . '&titles=' . implode('|', array_map('rawurlencode', $files))
        . '&prop=imageinfo&iilimit=1&iiprop=url&iiurlwidth=900');
    $out = [];
    foreach (($d2['query']['pages'] ?? []) as $p) {
        $title = (string) ($p['title'] ?? '');
        foreach (($p['imageinfo'] ?? []) as $ii) {
            $src = (string) ($ii['thumburl'] ?? $ii['url'] ?? '');
            if ($src !== '' && uni_photos_is_photo($src, $title)) {
                $out[] = ['src' => $src, 'w' => 0, 'h' => 0,
                          'title' => $title !== '' ? $title : $uni,
                          'score' => uni_photos_photo_score($title),
                          'source' => 'Wikimedia'];
            }
        }
    }
    // Campus / building / aerial shots first; portraits and random items last.
    usort($out, static function (array $a, array $b): int {
        return ($b['score'] ?? 0) <=> ($a['score'] ?? 0);
    });
    foreach ($out as &$ph) unset($ph['score']);
    unset($ph);
    return $out;
}

/** Heuristic relevance score from a Wikimedia File: title. */
function uni_photos_photo_score(string $title): int
{
    $s = strtolower($title);
    $score = 0;
    foreach (['campus', 'aerial', 'main building', 'university', 'college',
              'hall', 'library', 'quad', 'entrance', 'architecture', 'building'] as $k) {
        if (strpos($s, $k) !== false) $score += 4;
    }
    foreach (['portrait', 'student', 'people', 'conference', 'sport', 'game',
              'award', 'medal', 'logo', 'sign', 'plaque'] as $k) {
        if (strpos($s, $k) !== false) $score -= 3;
    }
    return $score;
}

/** Keep real photographs, drop logos / coats of arms / flags / diagrams. */
function uni_photos_is_photo(string $src, string $title): bool
{
    $s = strtolower($src . ' ' . $title);
    if (strpos($s, '.svg') !== false) return false;
    if (preg_match('~\.(pdf|webm|ogv|gif|tif|tiff)(\?|$)~', $s)) return false;
    $bad = ['logo', 'coat of arms', 'coat-of-arms', 'crest', 'seal', 'emblem',
            'icon', 'flag', 'map', 'diagram', 'signature', 'plaque', 'stamp',
            'coatofarms', 'wordmark', 'symbol'];
    foreach ($bad as $b) if (strpos($s, $b) !== false) return false;
    return true;
}

function uni_photos_api(string $url): array
{
    // Wikipedia occasionally returns an empty/429 response under rapid calls;
    // a couple of short retries make the gallery reliable.
    for ($attempt = 0; $attempt < 2; $attempt++) {
        $ch = curl_init($url);
        if ($ch === false) return [];
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_TIMEOUT => 3,
            CURLOPT_CONNECTTIMEOUT => 2,
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_USERAGENT => 'CSC-Outreach/1.0 (university photo gallery)',
        ]);
        $body = (string) curl_exec($ch);
        $code = (int) curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        if ($code === 200 && $body !== '') {
            $d = json_decode($body, true);
            if (is_array($d)) return $d;
        }
        if ($attempt < 1) usleep(200000); // short backoff
    }
    return [];
}

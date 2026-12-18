<?php

declare(strict_types=1);

/** Removes comments, which hold skeletons and disabled links that are not part of the manual. */
function without_comments(string $xml): string
{
    return preg_replace('~<!--.*?-->~s', '', $xml);
}

/**
 * Finds cross-references whose target id exists nowhere in the manual.
 *
 * @param array<string, string> $pages path => XML
 * @return array<string, list<string>> missing id => paths that link to it
 */
function unresolved_linkends(array $pages): array
{
    $ids = [];
    $references = [];
    foreach ($pages as $path => $xml) {
        $xml = without_comments($xml);
        if (preg_match_all('~\bxml:id\s*=\s*(?:"([^"]+)"|\'([^\']+)\')~', $xml, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $ids[$match[1] !== '' ? $match[1] : $match[2]] = true;
            }
        }
        if (preg_match_all('~<(?:link|xref)\b[^>]*?\blinkend\s*=\s*(?:"([^"]+)"|\'([^\']+)\')~s', $xml, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $references[$match[1] !== '' ? $match[1] : $match[2]][$path] = true;
            }
        }
    }

    $missing = [];
    foreach ($references as $id => $paths) {
        if (!isset($ids[$id])) {
            $missing[$id] = array_keys($paths);
        }
    }
    ksort($missing);

    return $missing;
}

/**
 * URLs written in a page's prose and links, leaving out code samples, which use made-up addresses.
 *
 * @return list<string>
 */
function prose_urls(string $xml): array
{
    $xml = without_comments($xml);
    $xml = preg_replace('~<!\[CDATA\[.*?\]\]>~s', '', $xml);
    $xml = preg_replace('~<(programlisting|screen|userinput|computeroutput|literal|filename)\b[^>]*>.*?</\1>~s', '', $xml);

    preg_match_all('~https?://[^\s"\'<>)\]]+~', $xml, $matches);

    return array_values(array_unique(array_map('clean_url', $matches[0])));
}

/**
 * URLs defined by the manual's entity files, keyed by entity name where the file names one.
 *
 * @return array<string, string> url => entity name or ''
 */
function entity_urls(string $text): array
{
    $urls = [];
    if (preg_match_all('~<entity\s+name="([^"]+)"[^>]*>\s*(https?://[^<\s]+)\s*</entity>~', $text, $matches, PREG_SET_ORDER)) {
        foreach ($matches as $match) {
            $urls[clean_url($match[2])] = $match[1];
        }
    }
    if (preg_match_all('~https?://[^\s"\'<>)\]]+~', $text, $matches)) {
        foreach ($matches[0] as $url) {
            $urls[clean_url($url)] ??= '';
        }
    }

    return $urls;
}

function clean_url(string $url): string
{
    return html_entity_decode(rtrim($url, '.,;:'), ENT_QUOTES | ENT_XML1);
}

/** Addresses that are examples, placeholders or reserved, and so can never be checked. */
function is_checkable_url(string $url): bool
{
    $host = parse_url($url, PHP_URL_HOST);
    if (!is_string($host) || !str_contains($host, '.')) {
        return false;
    }
    if (preg_match('~(^|\.)(example\.(com|org|net)|example|test|invalid|localhost)$~', $host)) {
        return false;
    }
    if (preg_match('~^\d+(\.\d+){0,3}$~', $host) || str_contains($url, '{') || str_contains($url, '$') || str_contains($url, '&')) {
        return false;
    }

    return true;
}

/**
 * Sorts probe results into problems.
 *
 * "dead" means the page is gone.  "blocked" means the server refused an automated request, which says nothing about the page.
 *
 * @param array<string, int> $statuses url => final HTTP status, 0 when nothing answered
 * @return array{dead: array<string, int>, blocked: array<string, int>}
 */
function classify_statuses(array $statuses): array
{
    $dead = [];
    $blocked = [];
    foreach ($statuses as $url => $status) {
        if ($status >= 200 && $status < 400) {
            continue;
        }
        if (in_array($status, [401, 403, 429, 999], true) || $status >= 500) {
            $blocked[$url] = $status;
            continue;
        }
        $dead[$url] = $status;
    }

    return ['dead' => $dead, 'blocked' => $blocked];
}

/**
 * Requests each URL, following redirects, and returns the final status.  Failures are retried once.
 *
 * @param list<string> $urls
 * @return array<string, int>
 */
function probe_urls(array $urls, int $parallel = 10): array
{
    $statuses = [];
    foreach (array_chunk($urls, $parallel) as $batch) {
        $statuses += probe_batch($batch);
    }

    $retry = array_keys(array_filter($statuses, static fn(int $status): bool => $status === 0 || $status >= 500));
    foreach (array_chunk($retry, $parallel) as $batch) {
        $statuses = probe_batch($batch) + $statuses;
    }

    return $statuses;
}

/**
 * @param list<string> $urls
 * @return array<string, int>
 */
function probe_batch(array $urls): array
{
    $multi = curl_multi_init();
    $handles = [];
    foreach ($urls as $url) {
        $handle = curl_init($url);
        curl_setopt_array($handle, [
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 8,
            CURLOPT_TIMEOUT => 25,
            CURLOPT_CONNECTTIMEOUT => 10,
            CURLOPT_USERAGENT => 'Mozilla/5.0 (X11; Linux x86_64) manual-link-check',
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_WRITEFUNCTION => static fn($handle, string $chunk): int => -1,
        ]);
        curl_multi_add_handle($multi, $handle);
        $handles[$url] = $handle;
    }

    do {
        $status = curl_multi_exec($multi, $running);
        if ($running) {
            curl_multi_select($multi, 1.0);
        }
    } while ($running && $status === CURLM_OK);

    $statuses = [];
    foreach ($handles as $url => $handle) {
        $statuses[$url] = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
        curl_multi_remove_handle($multi, $handle);
    }
    curl_multi_close($multi);

    return $statuses;
}

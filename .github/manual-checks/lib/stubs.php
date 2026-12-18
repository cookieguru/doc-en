<?php

declare(strict_types=1);

require_once __DIR__ . '/synopses.php';

/**
 * Reads the synopses of every page under a manual checkout.
 *
 * @return array<string, array<string, list<array>>> relative path => function name => synopsis entries
 */
function read_signatures(string $root, array $entities): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $signatures = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/reference", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace('\\', '/', (string) $file);
        if (!str_ends_with($path, '.xml')) {
            continue;
        }
        $entries = synopsis_entries((string) file_get_contents($path), $entities);
        if ($entries !== []) {
            $signatures[substr($path, strlen($root) + 1)] = $entries;
        }
    }
    ksort($signatures);

    return $signatures;
}

/**
 * Lists the places where the manual's synopsis differs from the one generated from a php-src stub.
 *
 * Synopses that the manual overrides by hand, and names documented a different number of times, are skipped.
 *
 * @return list<array{page: string, name: string, kind: string, manual: string, stub: string}>
 */
function stub_mismatches(array $manual, array $stub): array
{
    $found = [];
    foreach ($manual as $page => $names) {
        foreach ($names as $name => $manualEntries) {
            $stubEntries = $stub[$page][$name] ?? null;
            if ($stubEntries === null || count($stubEntries) !== count($manualEntries) || has_override($manualEntries)) {
                continue;
            }
            foreach ($manualEntries as $index => $entry) {
                $other = $stubEntries[$index];
                if ($entry['params'] !== $other['params']) {
                    $found[] = ['page' => $page, 'name' => $name, 'kind' => 'params', 'manual' => signature_text($entry, false), 'stub' => signature_text($other, false)];
                } elseif ($entry['return'] !== $other['return']) {
                    $found[] = ['page' => $page, 'name' => $name, 'kind' => 'return', 'manual' => $entry['return'], 'stub' => $other['return']];
                }
            }
        }
    }

    return $found;
}

/** @param list<array{conditional: bool}> $entries */
function has_override(array $entries): bool
{
    foreach ($entries as $entry) {
        if ($entry['conditional']) {
            return true;
        }
    }

    return false;
}

function signature_text(array $entry, bool $withReturn = true): string
{
    return ($withReturn ? $entry['return'] . ' ' : '') . '(' . implode(', ', $entry['params']) . ')';
}

/**
 * Finds signature changes between consecutive PHP versions that the page's changelog never mentions.
 *
 * A change counts as mentioned when the page, with entities expanded, contains the version "X.Y.0".
 *
 * @param array<string, array> $snapshots version label such as "8.1" => signatures, oldest first
 * @param array<string, string> $pageText relative path => page text with entities expanded
 * @return list<array{page: string, name: string, version: string, kind: string, from: string, to: string}>
 */
function changelog_gaps(array $snapshots, array $pageText): array
{
    $versions = array_keys($snapshots);
    $latest = $snapshots[end($versions)] ?? [];
    $found = [];

    for ($i = 1; $i < count($versions); $i++) {
        $before = $snapshots[$versions[$i - 1]];
        $after = $snapshots[$versions[$i]];
        $mention = $versions[$i] . '.0';

        foreach ($latest as $page => $names) {
            foreach (array_keys($names) as $name) {
                $a = $before[$page][$name] ?? null;
                $b = $after[$page][$name] ?? null;
                if ($a === null || $b === null || count($a) !== count($b) || has_override($a)) {
                    continue;
                }
                if (str_contains($pageText[$page] ?? '', $mention)) {
                    continue;
                }
                foreach ($a as $index => $entry) {
                    $other = $b[$index];
                    if ($entry['params'] !== $other['params']) {
                        $found[] = ['page' => $page, 'name' => $name, 'version' => $mention, 'kind' => 'params', 'from' => signature_text($entry, false), 'to' => signature_text($other, false)];
                    } elseif ($entry['return'] !== $other['return']) {
                        $found[] = ['page' => $page, 'name' => $name, 'version' => $mention, 'kind' => 'return', 'from' => $entry['return'], 'to' => $other['return']];
                    }
                }
            }
        }
    }

    return $found;
}

/**
 * Finds functions that the stubs mark as deprecated and whose synopsis in the manual has no deprecation attribute.
 *
 * "mentioned" says whether the page's text already uses the word "deprecated".
 *
 * @param array<string, string> $pageText relative path => page text with entities expanded
 * @return list<array{page: string, name: string, attribute: string, mentioned: bool}>
 */
function deprecation_gaps(array $manual, array $stub, array $pageText): array
{
    $found = [];
    foreach ($stub as $page => $names) {
        foreach ($names as $name => $stubEntries) {
            $manualEntries = $manual[$page][$name] ?? null;
            if ($manualEntries === null) {
                continue;
            }
            $attribute = $stubEntries[0]['deprecated'] ?? null;
            if ($attribute === null) {
                continue;
            }
            $documented = false;
            foreach ($manualEntries as $entry) {
                $documented = $documented || $entry['deprecated'] !== null;
            }
            if (!$documented) {
                $found[] = [
                    'page' => $page,
                    'name' => $name,
                    'attribute' => $attribute,
                    'mentioned' => stripos($pageText[$page] ?? '', 'deprecated') !== false,
                ];
            }
        }
    }

    return $found;
}

/**
 * Page text with entities expanded, so that changelog rows supplied by entities are visible.
 *
 * @return array<string, string>
 */
function read_page_text(string $root, array $entities): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $text = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator("$root/reference", FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace('\\', '/', (string) $file);
        if (str_ends_with($path, '.xml')) {
            $text[substr($path, strlen($root) + 1)] = expand_entities((string) file_get_contents($path), $entities);
        }
    }

    return $text;
}

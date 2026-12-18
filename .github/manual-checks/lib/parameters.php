<?php

declare(strict_types=1);

require_once __DIR__ . '/synopses.php';

/**
 * Compares the parameter names in a page's synopses with the entries in its Parameters section.
 *
 * Pages with no top-level parameter entries are skipped: they are either undocumented or have no parameters.
 * The object that a procedural synopsis takes first may be documented or not, so it is never reported.
 * When an xi:include pulls in entries by position, the names can't be known, so nothing is reported as missing.
 *
 * @return array{missing: list<string>, extra: list<string>}|null null when there is nothing to report
 */
function parameter_mismatches(string $xml, array $entities = []): ?array
{
    $document = load_page($xml, $entities);
    if ($document === null) {
        return null;
    }

    $included = included_parameters($xml);
    $documented = array_values(array_unique(array_merge(documented_parameters($document), $included['names'])));
    if ($documented === []) {
        return null;
    }

    [$synopsisNames, $optional] = synopsis_parameter_names(synopsis_entries($xml, $entities));
    $missing = $included['unresolved'] ? [] : array_values(array_diff($synopsisNames, $documented, $optional));
    $extra = array_values(array_diff($documented, $synopsisNames, $optional));

    if ($missing === [] && $extra === []) {
        return null;
    }

    return ['missing' => $missing, 'extra' => $extra];
}

/**
 * @param array<string, list<array{names: list<string>}>> $synopses
 * @return array{list<string>, list<string>} all parameter names, and the ones that may go undocumented
 */
function synopsis_parameter_names(array $synopses): array
{
    $hasMethod = false;
    foreach (array_keys($synopses) as $name) {
        $hasMethod = $hasMethod || str_contains($name, '::');
    }

    $names = [];
    $optional = [];
    foreach ($synopses as $name => $entries) {
        foreach ($entries as $entry) {
            foreach ($entry['names'] as $position => $parameter) {
                $names[$parameter] = true;
                if ($hasMethod && !str_contains($name, '::') && $position === 0) {
                    $optional[$parameter] = true;
                }
            }
        }
    }

    return [array_keys($names), array_keys($optional)];
}

/** @return list<string> */
function documented_parameters(DOMDocument $document): array
{
    $names = [];
    foreach ($document->getElementsByTagName('refsect1') as $section) {
        if ($section->getAttribute('role') !== 'parameters') {
            continue;
        }
        foreach ($section->getElementsByTagName('varlistentry') as $entry) {
            if (is_nested_entry($entry, $section)) {
                continue;
            }
            foreach ($entry->childNodes as $term) {
                if (!$term instanceof DOMElement || $term->tagName !== 'term') {
                    continue;
                }
                foreach ($term->getElementsByTagName('parameter') as $parameter) {
                    $names[trim($parameter->textContent)] = true;
                }
            }
        }
    }

    return array_keys($names);
}

/** A varlistentry inside another varlistentry describes a value of a parameter, not a parameter. */
function is_nested_entry(DOMElement $entry, DOMElement $section): bool
{
    for ($node = $entry->parentNode; $node !== null && $node !== $section; $node = $node->parentNode) {
        if ($node instanceof DOMElement && $node->tagName === 'varlistentry') {
            return true;
        }
    }

    return false;
}

/**
 * Parameters whose entries are pulled in from another page with xi:include.
 *
 * "unresolved" is true when an include takes entries from a Parameters section without naming them.
 *
 * @return array{names: list<string>, unresolved: bool}
 */
function included_parameters(string $xml): array
{
    $names = [];
    $unresolved = false;
    preg_match_all('~<xi:include\b[^>]*\bxpointer="([^"]*)"~', $xml, $includes);
    foreach ($includes[1] as $pointer) {
        if (!str_contains($pointer, "@role='parameters'") && !preg_match('~\.parameters\.~', $pointer)) {
            continue;
        }

        $found = false;
        if (preg_match_all("~parameter\\[text\\(\\)\\s*=\\s*'([^']+)'\\]~", $pointer, $texts)) {
            array_push($names, ...$texts[1]);
            $found = true;
        }
        if (preg_match('~\.parameters\.([A-Za-z0-9_]+)$~', $pointer, $suffix)) {
            $names[] = $suffix[1];
            $found = true;
        }
        $unresolved = $unresolved || !$found;
    }

    return ['names' => $names, 'unresolved' => $unresolved];
}

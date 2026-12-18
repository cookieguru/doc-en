<?php

declare(strict_types=1);

function md_cell(string $text): string
{
    return str_replace(['|', "\n"], ['\\|', ' '], $text);
}

function md_code(string $text): string
{
    return '`' . str_replace('`', "'", $text) . '`';
}

/** @param list<list<string>> $rows */
function md_table(array $headers, array $rows): string
{
    if ($rows === []) {
        return "_None._\n\n";
    }

    $lines = ['| ' . implode(' | ', $headers) . ' |', '|' . str_repeat(' --- |', count($headers))];
    foreach ($rows as $row) {
        $lines[] = '| ' . implode(' | ', array_map('md_cell', $row)) . ' |';
    }

    return implode("\n", $lines) . "\n\n";
}

function md_section(string $title, int $count, string $body, bool $collapsed = false): string
{
    if ($collapsed) {
        return "<details><summary>$title ($count)</summary>\n\n$body</details>\n\n";
    }

    return "### $title ($count)\n\n$body";
}

/**
 * @param array<string, array{missing: list<string>, extra: list<string>}> $parameters page => mismatch
 */
function report_parameters(array $parameters): string
{
    $rows = [];
    foreach ($parameters as $page => $mismatch) {
        $rows[] = [
            md_code($page),
            implode(', ', array_map('md_code', $mismatch['missing'])),
            implode(', ', array_map('md_code', $mismatch['extra'])),
        ];
    }

    return md_section('Synopsis and Parameters section disagree', count($rows), md_table(['Page', 'In synopsis only', 'In Parameters only'], $rows));
}

/**
 * @param array{linkends: array<string, list<string>>, dead: array<string, array{status: int, where: list<string>}>, blocked: int, checked: int} $links
 */
function report_links(array $links): string
{
    $linkends = [];
    foreach ($links['linkends'] as $id => $paths) {
        $linkends[] = [md_code($id), implode(', ', array_map('md_code', array_slice($paths, 0, 3)))];
    }

    $dead = [];
    foreach ($links['dead'] as $url => $info) {
        $dead[] = [$url, (string) $info['status'], implode(', ', array_map('md_code', array_slice($info['where'], 0, 3)))];
    }

    return md_section('Cross-references to ids that do not exist', count($linkends), md_table(['Id', 'Linked from'], $linkends))
        . md_section('Dead URLs', count($dead), "Checked {$links['checked']} URLs; {$links['blocked']} refused automated requests and are not listed.\n\n" . md_table(['URL', 'Status', 'Used in'], $dead));
}

/**
 * @param list<array{page: string, name: string, kind: string, manual: string, stub: string}> $release
 * @param list<array{page: string, name: string, kind: string, manual: string, stub: string}> $master
 */
function report_stub_mismatches(string $releaseLabel, array $release, array $master): string
{
    $key = static fn(array $m): string => $m['page'] . '|' . $m['name'] . '|' . $m['kind'] . '|' . $m['stub'];
    $inMaster = array_flip(array_map($key, $master));
    $both = array_values(array_filter($release, static fn(array $m): bool => isset($inMaster[$key($m)])));
    $onlyRelease = count($release) - count($both);
    $inRelease = array_flip(array_map($key, $release));
    $onlyMaster = count(array_filter($master, static fn(array $m): bool => !isset($inRelease[$key($m)])));

    $params = [];
    $returns = [];
    foreach ($both as $m) {
        $row = [md_code($m['page']), md_code($m['name']), md_code($m['manual']), md_code($m['stub'])];
        if ($m['kind'] === 'params') {
            $params[] = $row;
        } else {
            $returns[] = $row;
        }
    }
    $headers = ['Page', 'Function', 'Manual', 'Stub'];

    return md_section("Parameters differ from the $releaseLabel and master stubs", count($params), md_table($headers, $params))
        . md_section("Return types differ from the $releaseLabel and master stubs", count($returns), md_table($headers, $returns), true)
        . "Differences from only the $releaseLabel stubs: $onlyRelease.  From only master (unreleased): $onlyMaster.\n\n";
}

/**
 * @param list<array{page: string, name: string, version: string, kind: string, from: string, to: string}> $gaps
 */
function report_changelog_gaps(array $gaps): string
{
    $params = [];
    $returns = [];
    $trivial = 0;
    foreach ($gaps as $gap) {
        $row = [md_code($gap['page']), md_code($gap['name']), $gap['version'], md_code($gap['from']), md_code($gap['to'])];
        if ($gap['kind'] === 'params') {
            $params[] = $row;
        } elseif ($gap['from'] === 'bool' && $gap['to'] === 'true') {
            $trivial++;
        } else {
            $returns[] = $row;
        }
    }
    $headers = ['Page', 'Function', 'Version', 'Before', 'After'];

    return md_section('Parameter changes with no changelog entry', count($params), md_table($headers, $params))
        . md_section('Return type changes with no changelog entry', count($returns), md_table($headers, $returns), true)
        . "Not listed: $trivial changes from `bool` to `true`.\n\n";
}

/**
 * @param list<array{page: string, name: string, attribute: string, mentioned: bool}> $gaps
 */
function report_deprecations(array $gaps): string
{
    $silent = [];
    $attributeOnly = [];
    foreach ($gaps as $gap) {
        $row = [md_code($gap['page']), md_code($gap['name']), md_code($gap['attribute'])];
        if ($gap['mentioned']) {
            $attributeOnly[] = $row;
        } else {
            $silent[] = $row;
        }
    }
    $headers = ['Page', 'Function', 'Stub attribute'];

    return md_section('Deprecated in the stubs, never called deprecated on the page', count($silent), md_table($headers, $silent))
        . md_section('Page says deprecated, synopsis has no attribute', count($attributeOnly), md_table($headers, $attributeOnly), true);
}

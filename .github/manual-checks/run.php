<?php

declare(strict_types=1);

/**
 * Entry point for the manual checks.
 *
 *   php run.php parameters --root=en --out=parameters.json
 *   php run.php links --root=en --out=links.json [--offline]
 *   php run.php stub-signatures --docs=docs --root=en --branch=PHP-8.5 --sha=abc --out=sigs-PHP-8.5.json
 *   php run.php report --root=en --parameters=... --links=... --sigs=DIR --out=report.md
 */

foreach (glob(__DIR__ . '/lib/*.php') as $file) {
    require_once $file;
}

const RELEASE_BRANCHES = ['PHP-8.0', 'PHP-8.1', 'PHP-8.2', 'PHP-8.3', 'PHP-8.4', 'PHP-8.5'];

function options(array $argv): array
{
    $options = [];
    foreach (array_slice($argv, 2) as $argument) {
        if (preg_match('~^--([a-z-]+)(?:=(.*))?$~s', $argument, $match)) {
            $options[$match[1]] = $match[2] ?? '1';
        }
    }

    return $options;
}

function require_option(array $options, string $name): string
{
    if (!isset($options[$name])) {
        fwrite(STDERR, "Missing --$name\n");
        exit(2);
    }

    return $options[$name];
}

function manual_pages(string $root): array
{
    $root = rtrim(str_replace('\\', '/', $root), '/');
    $pages = [];
    $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root, FilesystemIterator::SKIP_DOTS));
    foreach ($files as $file) {
        $path = str_replace('\\', '/', (string) $file);
        if (str_ends_with($path, '.xml') && !str_contains($path, '/.git/')) {
            $pages[substr($path, strlen($root) + 1)] = (string) file_get_contents($path);
        }
    }

    return $pages;
}

function write_json(string $path, array $data): void
{
    file_put_contents($path, json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR) . "\n");
}

function read_json(string $path): array
{
    return json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);
}

function command_parameters(array $options): void
{
    $root = require_option($options, 'root');
    $entities = manual_entities($root);
    $found = [];
    foreach (manual_pages($root) as $path => $xml) {
        if (!str_starts_with($path, 'reference/')) {
            continue;
        }
        $mismatch = parameter_mismatches($xml, $entities);
        if ($mismatch !== null) {
            $found[$path] = $mismatch;
        }
    }
    ksort($found);
    write_json(require_option($options, 'out'), $found);
    echo count($found), " pages with parameter mismatches\n";
}

function command_links(array $options): void
{
    $root = require_option($options, 'root');
    $pages = manual_pages($root);
    $linkends = unresolved_linkends($pages);

    $where = [];
    foreach ($pages as $path => $xml) {
        if (str_ends_with($path, '.ent')) {
            continue;
        }
        foreach (prose_urls($xml) as $url) {
            $where[$url][] = $path;
        }
    }
    foreach (glob(rtrim($root, '/\\') . '/{entities/*.ent,language-snippets.ent,reference/*/entities.ent}', GLOB_BRACE) as $file) {
        $label = basename($file);
        foreach (entity_urls((string) file_get_contents($file)) as $url => $name) {
            $where[$url][] = $name !== '' ? "$label &$name;" : $label;
        }
    }

    $urls = array_values(array_filter(array_keys($where), 'is_checkable_url'));
    sort($urls);

    $dead = [];
    $blocked = 0;
    if (!isset($options['offline'])) {
        $classified = classify_statuses(probe_urls($urls));
        $blocked = count($classified['blocked']);
        foreach ($classified['dead'] as $url => $status) {
            $dead[$url] = ['status' => $status, 'where' => array_values(array_unique($where[$url]))];
        }
    }

    write_json(require_option($options, 'out'), [
        'linkends' => $linkends,
        'dead' => $dead,
        'blocked' => $blocked,
        'checked' => isset($options['offline']) ? 0 : count($urls),
    ]);
    echo count($linkends), " unresolved cross-references, ", count($dead), " dead URLs of ", count($urls), "\n";
}

function command_stub_signatures(array $options): void
{
    $entities = manual_entities(require_option($options, 'root'));
    write_json(require_option($options, 'out'), [
        'branch' => require_option($options, 'branch'),
        'sha' => $options['sha'] ?? '',
        'signatures' => read_signatures(require_option($options, 'docs'), $entities),
    ]);
}

function command_report(array $options): void
{
    $root = require_option($options, 'root');
    $entities = manual_entities($root);
    $manual = read_signatures($root, $entities);
    $pageText = read_page_text($root, $entities);

    $snapshots = [];
    $refs = [];
    foreach (glob(rtrim(require_option($options, 'sigs'), '/\\') . '/sigs-*.json') as $file) {
        $data = read_json($file);
        $snapshots[$data['branch']] = $data['signatures'];
        $refs[$data['branch']] = $data['sha'];
    }
    $release = 'PHP-8.5';
    $history = [];
    foreach (RELEASE_BRANCHES as $branch) {
        if (isset($snapshots[$branch])) {
            $history[substr($branch, 4)] = $snapshots[$branch];
        }
    }

    $report = "## Manual checks\n\n";
    if (isset($options['manual-sha'])) {
        $report .= 'php/doc-en at `' . substr($options['manual-sha'], 0, 9) . "`.  php-src:\n\n";
        foreach ($refs as $branch => $sha) {
            $report .= "* `$branch` at `" . substr($sha, 0, 9) . "`\n";
        }
        $report .= "\n";
    }

    $report .= "## Parameters\n\n" . report_parameters(read_json(require_option($options, 'parameters')));
    $report .= "## Links\n\n" . report_links(read_json(require_option($options, 'links')));

    if (isset($snapshots[$release], $snapshots['master'])) {
        $report .= "## Synopses against php-src\n\n"
            . report_stub_mismatches($release, stub_mismatches($manual, $snapshots[$release]), stub_mismatches($manual, $snapshots['master']));
        $report .= "## Deprecations\n\n" . report_deprecations(deprecation_gaps($manual, $snapshots[$release], $pageText));
    }
    if (count($history) > 1) {
        $report .= "## Changelogs\n\n" . report_changelog_gaps(changelog_gaps($history, $pageText));
    }

    file_put_contents(require_option($options, 'out'), $report);
    echo strlen($report), " bytes of report\n";
}

$commands = [
    'parameters' => 'command_parameters',
    'links' => 'command_links',
    'stub-signatures' => 'command_stub_signatures',
    'report' => 'command_report',
];

if (!isset($argv[1], $commands[$argv[1]])) {
    fwrite(STDERR, 'Usage: php run.php {' . implode('|', array_keys($commands)) . "} [--option=value ...]\n");
    exit(2);
}

$commands[$argv[1]](options($argv));

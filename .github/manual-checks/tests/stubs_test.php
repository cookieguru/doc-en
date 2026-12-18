<?php

declare(strict_types=1);

function entry_for(string $return, array $params, ?string $deprecated = null, bool $conditional = false): array
{
    return ['return' => $return, 'params' => $params, 'names' => [], 'deprecated' => $deprecated, 'conditional' => $conditional];
}

function test_stub_mismatches_report_parameter_and_return_differences(): void
{
    $manual = ['p.xml' => ['f' => [entry_for('int', ['int $list'])], 'g' => [entry_for('bool', [])], 'h' => [entry_for('int', [])]]];
    $stub = ['p.xml' => ['f' => [entry_for('int', ['int $strings'])], 'g' => [entry_for('true', [])], 'h' => [entry_for('int', [])]]];

    $found = stub_mismatches($manual, $stub);

    assert_same(2, count($found));
    assert_same(['f', 'params', '(int $list)', '(int $strings)'], [$found[0]['name'], $found[0]['kind'], $found[0]['manual'], $found[0]['stub']]);
    assert_same(['g', 'return', 'bool', 'true'], [$found[1]['name'], $found[1]['kind'], $found[1]['manual'], $found[1]['stub']]);
}

function test_stub_mismatches_skip_hand_written_overrides(): void
{
    $manual = ['p.xml' => ['f' => [entry_for('int', ['int $a'], null, true)]]];
    $stub = ['p.xml' => ['f' => [entry_for('int', ['int $b'])]]];

    assert_same([], stub_mismatches($manual, $stub));
}

function test_changelog_gaps_ignore_versions_the_page_mentions(): void
{
    $snapshots = [
        '8.2' => ['p.xml' => ['f' => [entry_for('int', ['int $a'])], 'g' => [entry_for('int', ['int $a'])]]],
        '8.3' => ['p.xml' => ['f' => [entry_for('int', ['int $a', 'array $options = []'])], 'g' => [entry_for('int', ['int $a', 'int $b'])]]],
    ];
    $pageText = ['p.xml' => '<entry>8.3.0</entry>'];

    assert_same([], changelog_gaps($snapshots, $pageText));

    $gaps = changelog_gaps($snapshots, ['p.xml' => '<entry>8.0.0</entry>']);
    assert_same(['f', 'g'], array_column($gaps, 'name'));
    assert_same('8.3.0', $gaps[0]['version']);
}

function test_deprecation_gaps_report_functions_the_manual_does_not_mark(): void
{
    $stub = ['p.xml' => ['old' => [entry_for('void', [], '#[\\Deprecated]')], 'older' => [entry_for('void', [], '#[\\Deprecated]')], 'new' => [entry_for('void', [])]]];
    $manual = ['p.xml' => ['old' => [entry_for('void', [])], 'older' => [entry_for('void', [], '#[\\Deprecated]')], 'new' => [entry_for('void', [])]]];

    $gaps = deprecation_gaps($manual, $stub, ['p.xml' => 'This function is deprecated.']);

    assert_same(1, count($gaps));
    assert_same(['old', true], [$gaps[0]['name'], $gaps[0]['mentioned']]);
}

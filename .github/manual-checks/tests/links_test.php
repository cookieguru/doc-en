<?php

declare(strict_types=1);

function test_cross_references_to_missing_ids_are_reported(): void
{
    $pages = [
        'a.xml' => '<refentry xml:id="a"><link linkend="b">b</link><link linkend="gone">x</link><xref linkend=\'single\'/></refentry>',
        'b.xml' => '<refentry xml:id=\'b\'><!-- <link linkend="commented"> --></refentry>',
    ];

    assert_same(['gone' => ['a.xml'], 'single' => ['a.xml']], unresolved_linkends($pages));
}

function test_prose_urls_skip_code_samples(): void
{
    $xml = '<para>See <link xlink:href="https://php.net/a">a</link> or https://example.net/b.</para>'
        . '<programlisting><![CDATA[$x = "https://made.up/c";]]></programlisting>'
        . '<screen>https://made.up/d</screen><!-- https://made.up/e -->';

    assert_same(['https://php.net/a', 'https://example.net/b'], prose_urls($xml));
}

function test_entity_urls_are_named_where_the_file_names_them(): void
{
    $text = '<entity name="url.tidy.conf">https://api.html-tidy.org/#quick-reference</entity> and https://php.net/x.';

    assert_same(['https://api.html-tidy.org/#quick-reference' => 'url.tidy.conf', 'https://php.net/x' => ''], entity_urls($text));
}

function test_placeholder_addresses_are_not_checked(): void
{
    assert_same(true, is_checkable_url('https://www.php.net/manual'));
    foreach (['http://localhost/x', 'https://example.com/', 'http://192.0.2.1/', 'http://user:pass@host/', 'https://a.test/x', 'http://x/{id}'] as $url) {
        assert_same(false, is_checkable_url($url), $url);
    }
}

function test_statuses_are_sorted_into_dead_and_blocked(): void
{
    $result = classify_statuses([
        'https://ok.test/' => 200,
        'https://moved.test/' => 301,
        'https://gone.test/' => 404,
        'https://nothing.test/' => 0,
        'https://refused.test/' => 403,
        'https://busy.test/' => 429,
        'https://broken.test/' => 503,
    ]);

    assert_same(['https://gone.test/' => 404, 'https://nothing.test/' => 0], $result['dead']);
    assert_same(['https://refused.test/' => 403, 'https://busy.test/' => 429, 'https://broken.test/' => 503], $result['blocked']);
}

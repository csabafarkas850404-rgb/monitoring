<?php

namespace Tests\Unit\Support;

use App\Support\DocHeadings;
use PHPUnit\Framework\TestCase;

class DocHeadingsTest extends TestCase
{
    public function test_numbered_headings_get_section_style_ids_used_by_cross_references(): void
    {
        $result = DocHeadings::process('<h2>1. Hogyan működik</h2><h3>1.4b Meglévő előfizetés</h3><h3>10.5 <code>user_locations</code> tábla</h3>');

        $this->assertSame(['s1', 's1-4b', 's10-5'], array_column($result['toc'], 'id'));
        $this->assertStringContainsString('<h3 id="s1-4b" class="doc-heading">', $result['html']);
    }

    public function test_unnumbered_headings_get_an_ascii_slug_and_duplicates_are_numbered(): void
    {
        $result = DocHeadings::process('<h2>Ellenőrzés</h2><h2>Ellenőrzés</h2>');

        $this->assertSame(['ellenorzes', 'ellenorzes-2'], array_column($result['toc'], 'id'));
    }

    public function test_an_existing_id_is_kept(): void
    {
        $result = DocHeadings::process('<h2 id="egyedi">Valami</h2>');

        $this->assertSame('egyedi', $result['toc'][0]['id']);
    }

    public function test_the_toc_lists_h2_and_h3_with_their_text_but_not_h4(): void
    {
        $result = DocHeadings::process('<h2>A</h2><h3>B</h3><h4>C</h4>');

        $this->assertSame([
            ['id' => 'a', 'text' => 'A', 'level' => 2],
            ['id' => 'b', 'text' => 'B', 'level' => 3],
        ], $result['toc']);
        $this->assertStringContainsString('id="c"', $result['html']);
    }

    public function test_every_heading_gets_an_anchor_link_and_the_other_markup_is_untouched(): void
    {
        $result = DocHeadings::process('<p>Szöveg</p><h2>Cím</h2><pre><code>a &lt; b</code></pre>');

        $this->assertStringContainsString('<a href="#cim" class="doc-anchor" aria-label="Cím">#</a>', $result['html']);
        $this->assertStringContainsString('<p>Szöveg</p>', $result['html']);
        $this->assertStringContainsString('<pre><code>a &lt; b</code></pre>', $result['html']);
    }

    public function test_a_heading_marked_data_toc_false_gets_an_id_but_stays_out_of_the_toc(): void
    {
        $result = DocHeadings::process('<h3 id="sum-auth" data-toc="false">Belépés</h3><h3 id="grp-auth">Belépés</h3>');

        $this->assertSame(['grp-auth'], array_column($result['toc'], 'id'));
        $this->assertStringContainsString('id="sum-auth"', $result['html']);
    }
}

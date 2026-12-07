<?php

namespace Tests\Unit\Monitoring\Audit;

use App\Domain\Monitoring\Audit\AccessibilityRules;
use App\Domain\Monitoring\Audit\AuditFinding;
use Dom\HTMLDocument;
use PHPUnit\Framework\TestCase;

class AccessibilityRulesTest extends TestCase
{
    /**
     * @return array<string, array<string, string|int>>
     */
    private function findings(string $html): array
    {
        $result = [];
        foreach ((new AccessibilityRules)->evaluate(HTMLDocument::createFromString($html, LIBXML_NOERROR)) as $finding) {
            /** @var AuditFinding $finding */
            $result[$finding->code] = $finding->params;
        }

        return $result;
    }

    private function page(string $body, string $lang = 'en'): string
    {
        return '<!doctype html><html'.($lang === '' ? '' : ' lang="'.$lang.'"').'><head><title>T</title></head><body>'.$body.'</body></html>';
    }

    public function test_a_clean_page_has_no_findings(): void
    {
        $body = '<h1>Title</h1><h2>Sub</h2><img src="a.png" alt="A cat"><a href="/x">Read more</a><button>Send</button>'
            .'<label for="email">Email</label><input id="email" type="email"><input type="hidden" name="t"><input type="submit" value="Go">';

        $this->assertSame([], $this->findings($this->page($body)));
    }

    public function test_it_flags_a_missing_html_lang(): void
    {
        $this->assertArrayHasKey('missing_html_lang', $this->findings($this->page('<h1>x</h1>', '')));
        $this->assertArrayNotHasKey('missing_html_lang', $this->findings($this->page('<h1>x</h1>')));
    }

    public function test_it_counts_images_without_an_alt_attribute_but_allows_empty_alt_and_presentation(): void
    {
        $body = '<img src="a"><img src="b"><img src="c" alt=""><img src="d" role="presentation"><img src="e" alt="Logo">';

        $this->assertSame(['count' => 2], $this->findings($this->page($body))['images_without_alt']);
    }

    public function test_it_counts_skipped_heading_levels(): void
    {
        $this->assertSame(['count' => 2], $this->findings($this->page('<h1>a</h1><h3>b</h3><h4>c</h4><h6>d</h6>'))['heading_order_skipped']);
        $this->assertArrayNotHasKey('heading_order_skipped', $this->findings($this->page('<h1>a</h1><h2>b</h2><h3>c</h3><h2>d</h2><h1>e</h1>')));
    }

    public function test_it_counts_form_fields_without_a_label(): void
    {
        $body = '<input type="text" name="a"><select name="b"></select><textarea name="c"></textarea>'
            .'<input type="text" aria-label="Search"><input type="text" title="Name"><label>Wrapped <input type="text"></label>'
            .'<label for="x">X</label><input id="x" type="text"><input type="checkbox" id="orphan">';

        $this->assertSame(['count' => 4], $this->findings($this->page($body))['form_fields_without_label']);
    }

    public function test_it_flags_empty_links_and_buttons_but_accepts_accessible_names(): void
    {
        $body = '<a href="/a"></a><a href="/b"> </a><a href="/c"><img src="i" alt=""></a>'
            .'<a href="/d" aria-label="Home"></a><a href="/e"><img src="i" alt="Home"></a><a href="/f"><svg><title>Menu</title></svg></a><a name="anchor"></a>'
            .'<button></button><button aria-label="Close"></button><button><span>Save</span></button>';

        $findings = $this->findings($this->page($body));

        $this->assertSame(['count' => 3], $findings['empty_links']);
        $this->assertSame(['count' => 1], $findings['empty_buttons']);
    }
}

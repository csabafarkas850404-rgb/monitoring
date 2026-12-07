<?php

namespace Tests\Unit\Monitoring\Audit;

use App\Domain\Monitoring\Audit\AuditFinding;
use App\Domain\Monitoring\Audit\SeoRules;
use Dom\HTMLDocument;
use PHPUnit\Framework\TestCase;

class SeoRulesTest extends TestCase
{
    /**
     * @return list<string>
     */
    private function codes(string $html): array
    {
        return array_map(fn (AuditFinding $finding): string => $finding->code, (new SeoRules)->evaluate(HTMLDocument::createFromString($html, LIBXML_NOERROR)));
    }

    private function goodPage(string $extraHead = '', string $body = '<h1>Welcome</h1>'): string
    {
        return '<!doctype html><html lang="en"><head><title>A perfectly good page title</title>'
            .'<meta name="description" content="'.str_repeat('A helpful description of the page. ', 2).'">'
            .'<link rel="canonical" href="https://example.com/">'.$extraHead.'</head><body>'.$body.'</body></html>';
    }

    public function test_a_well_formed_page_has_no_findings(): void
    {
        $this->assertSame([], $this->codes($this->goodPage()));
    }

    public function test_it_flags_a_missing_or_badly_sized_title(): void
    {
        $this->assertContains('missing_title', $this->codes('<html><head></head><body><h1>x</h1></body></html>'));
        $this->assertContains('missing_title', $this->codes('<html><head><title>   </title></head><body></body></html>'));
        $this->assertContains('title_too_short', $this->codes('<html><head><title>Home</title></head><body></body></html>'));
        $this->assertContains('title_too_long', $this->codes('<html><head><title>'.str_repeat('Long title ', 8).'</title></head><body></body></html>'));
    }

    public function test_it_flags_meta_description_problems_case_insensitively(): void
    {
        $this->assertContains('missing_meta_description', $this->codes('<html><head><title>A good enough title</title></head><body></body></html>'));
        $this->assertContains('meta_description_too_short', $this->codes('<html><head><META NAME="Description" content="short"></head></html>'));
        $this->assertContains('meta_description_too_long', $this->codes('<html><head><meta name="description" content="'.str_repeat('word ', 40).'"></head></html>'));
        $this->assertNotContains('missing_meta_description', $this->codes($this->goodPage()));
    }

    public function test_it_flags_missing_canonical_and_heading_problems(): void
    {
        $this->assertContains('missing_canonical', $this->codes('<html><head><title>A good enough title</title></head><body></body></html>'));
        $this->assertContains('missing_h1', $this->codes($this->goodPage(body: '<h2>Only a subheading</h2>')));
        $this->assertContains('multiple_h1', $this->codes($this->goodPage(body: '<h1>One</h1><h1>Two</h1>')));
    }

    public function test_it_flags_noindex(): void
    {
        $this->assertContains('noindex', $this->codes($this->goodPage('<meta name="robots" content="NOINDEX, follow">')));
        $this->assertNotContains('noindex', $this->codes($this->goodPage('<meta name="robots" content="index, follow">')));
    }

    public function test_it_reports_the_title_length_as_a_parameter(): void
    {
        $findings = (new SeoRules)->evaluate(HTMLDocument::createFromString('<html><head><title> Home </title></head></html>', LIBXML_NOERROR));
        $short = array_values(array_filter($findings, fn (AuditFinding $f): bool => $f->code === 'title_too_short'))[0];

        $this->assertSame(['length' => 4], $short->params);
    }
}

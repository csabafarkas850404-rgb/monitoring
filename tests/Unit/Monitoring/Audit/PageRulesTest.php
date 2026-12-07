<?php

namespace Tests\Unit\Monitoring\Audit;

use App\Domain\Monitoring\Audit\AuditFinding;
use App\Domain\Monitoring\Audit\LinkExtractor;
use App\Domain\Monitoring\Audit\MixedContentRules;
use App\Domain\Monitoring\Audit\RobotsRules;
use App\Domain\Monitoring\Enums\AuditIssueSeverity;
use Dom\HTMLDocument;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PageRulesTest extends TestCase
{
    public function test_mixed_content_is_counted_on_https_pages_only(): void
    {
        $html = '<html><head><link rel="stylesheet" href="http://cdn.example.com/a.css"></head><body>'
            .'<img src="http://x.example.com/a.png"><script src="https://safe.example.com/a.js"></script><iframe src="HTTP://frame.example.com"></iframe><img src="//cdn/a.png"></body></html>';
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        $findings = (new MixedContentRules)->evaluate($document, 'https://example.com/');

        $this->assertCount(1, $findings);
        $this->assertSame('mixed_content', $findings[0]->code);
        $this->assertSame(['count' => 3], $findings[0]->params);
        $this->assertSame([], (new MixedContentRules)->evaluate($document, 'http://example.com/'));
    }

    /**
     * @return array<string, array{string|null, bool, list<string>}>
     */
    public static function robots(): array
    {
        return [
            'no robots.txt and no sitemap' => [null, false, ['robots_txt_missing', 'sitemap_missing']],
            'no robots.txt but default sitemap' => [null, true, ['robots_txt_missing']],
            'allow all with sitemap line' => ["User-agent: *\nDisallow:\nSitemap: https://example.com/sitemap.xml", false, []],
            'sitemap line is case-insensitive' => ["user-agent: *\nSITEMAP: https://example.com/s.xml", false, []],
            'blocks everything' => ["User-agent: *\nDisallow: /\n", true, ['robots_txt_blocks_all']],
            'blocks everything with comments' => ["# test\nUser-agent: *   # all bots\nDisallow: /   # no\n", true, ['robots_txt_blocks_all']],
            'blocks only one bot' => ["User-agent: BadBot\nDisallow: /\n\nUser-agent: *\nDisallow: /admin\n", true, []],
            'bot group listed before the star group' => ["User-agent: Googlebot\nUser-agent: *\nDisallow: /\n", true, ['robots_txt_blocks_all']],
            'disallow root but allow something' => ["User-agent: *\nDisallow: /\nAllow: /public\n", true, []],
            'no sitemap anywhere' => ["User-agent: *\nDisallow: /tmp\n", false, ['sitemap_missing']],
        ];
    }

    /**
     * @param  list<string>  $expected
     */
    #[DataProvider('robots')]
    public function test_robots_and_sitemap_rules(?string $robots, bool $sitemapReachable, array $expected): void
    {
        $codes = array_map(fn (AuditFinding $finding): string => $finding->code, (new RobotsRules)->evaluate($robots, $sitemapReachable));

        $this->assertSame($expected, $codes);
    }

    public function test_blocking_everything_is_critical(): void
    {
        $findings = (new RobotsRules)->evaluate("User-agent: *\nDisallow: /", true);

        $this->assertSame(AuditIssueSeverity::Critical, $findings[0]->severity);
    }

    public function test_internal_links_are_resolved_deduplicated_and_limited(): void
    {
        $html = '<html><body>'
            .'<a href="/about">a</a><a href="/about#team">a2</a><a href="contact.html">c</a><a href="https://example.com/x?y=1">x</a>'
            .'<a href="https://other.com/page">ext</a><a href="mailto:a@example.com">m</a><a href="tel:+3612345">t</a><a href="javascript:void(0)">j</a><a href="#top">top</a>'
            .'<a href="//example.com/proto">p</a><a href="/blog/1">1</a><a href="/blog/2">2</a></body></html>';
        $document = HTMLDocument::createFromString($html, LIBXML_NOERROR);

        $links = (new LinkExtractor)->internalLinks($document, 'https://example.com/shop/', 50);

        $this->assertSame([
            'https://example.com/about',
            'https://example.com/shop/contact.html',
            'https://example.com/x?y=1',
            'https://example.com/proto',
            'https://example.com/blog/1',
            'https://example.com/blog/2',
        ], $links);
        $this->assertCount(3, (new LinkExtractor)->internalLinks($document, 'https://example.com/shop/', 3));
    }
}

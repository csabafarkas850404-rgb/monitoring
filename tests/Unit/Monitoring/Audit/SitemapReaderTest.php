<?php

namespace Tests\Unit\Monitoring\Audit;

use App\Domain\Monitoring\Audit\SitemapReader;
use PHPUnit\Framework\TestCase;

class SitemapReaderTest extends TestCase
{
    public function test_it_reads_page_urls_from_a_urlset_with_a_namespace(): void
    {
        $xml = '<?xml version="1.0" encoding="UTF-8"?><urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">'
            .'<url><loc>https://example.com/a</loc><lastmod>2026-01-01</lastmod></url><url><loc> https://example.com/b </loc></url></urlset>';

        $this->assertSame(['pages' => ['https://example.com/a', 'https://example.com/b'], 'sitemaps' => []], (new SitemapReader)->read($xml));
    }

    public function test_it_reads_child_sitemaps_from_a_sitemap_index(): void
    {
        $xml = '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>https://example.com/s1.xml</loc></sitemap><sitemap><loc>https://example.com/s2.xml</loc></sitemap></sitemapindex>';

        $this->assertSame(['pages' => [], 'sitemaps' => ['https://example.com/s1.xml', 'https://example.com/s2.xml']], (new SitemapReader)->read($xml));
    }

    public function test_invalid_or_empty_xml_gives_an_empty_result(): void
    {
        $empty = ['pages' => [], 'sitemaps' => []];

        $this->assertSame($empty, (new SitemapReader)->read('this is not xml'));
        $this->assertSame($empty, (new SitemapReader)->read(''));
        $this->assertSame($empty, (new SitemapReader)->read('<urlset><url></url></urlset>'));
    }

    public function test_external_entities_are_not_resolved(): void
    {
        $xml = '<?xml version="1.0"?><!DOCTYPE x [<!ENTITY e SYSTEM "file:///etc/passwd">]><urlset><url><loc>&e;</loc></url></urlset>';

        $result = (new SitemapReader)->read($xml);

        $this->assertStringNotContainsString('root:', implode('', $result['pages']));
    }
}

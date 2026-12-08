<?php

namespace App\Domain\Monitoring\Support;

/**
 * A nyitóoldal schema.org strukturált adata (JSON-LD): a termék (SoftwareApplication) és a GYIK
 * (FAQPage). PHP-ban épül, mert a Blade a '@context' kulcsot direktívaként értelmezné.
 */
class StructuredData
{
    /**
     * @param  list<array{question: string, answer: string}>  $faq
     */
    public static function landing(string $name, string $description, string $url, array $faq): string
    {
        $data = [
            '@context' => 'https://schema.org',
            '@graph' => [
                ['@type' => 'SoftwareApplication', 'name' => $name, 'applicationCategory' => 'BusinessApplication', 'operatingSystem' => 'Web', 'description' => $description, 'url' => $url],
                ['@type' => 'FAQPage', 'mainEntity' => array_map(fn (array $item): array => [
                    '@type' => 'Question',
                    'name' => $item['question'],
                    'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item['answer']],
                ], $faq)],
            ],
        ];

        // A HEX_TAG/HEX_AMP miatt a </script> vagy & a tartalomban sem törheti el a <script> blokkot.
        return (string) json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_AMP);
    }
}

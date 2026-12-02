<?php

namespace App\Support;

/**
 * A választható illusztrált avatarok (App\Enums\IllustratedAvatar) SVG
 * rajzolója - lásd App\Console\Commands\GenerateIllustratedAvatarsCommand,
 * ami a public/images/avatars/ alá írja őket. Determinisztikus: ugyanaz a
 * (nem, tónus, sorszám) mindig ugyanazt a képet adja, a sorszám választja
 * ki a szem/száj/kiegészítő kombinációt.
 *
 * Csak a 'cheeky' csoportot rajzolja (pajkos, absztrakt, rajzfilmes
 * figurák - szándékosan részletek nélkül). A 'classic' avatarok DiceBear
 * "avataaars" SVG-k, nem ez az osztály készíti őket.
 */
class IllustratedAvatarGenerator
{
    private const int SIZE = 280;

    private const array SKIN = [
        'light' => ['#FFE0C7', '#F9D4B4', '#F3C8A0', '#FCE3D0', '#EEC39A'],
        'dark' => ['#8D5524', '#6F4222', '#5C3A21', '#7A4B2A', '#4B2E1A'],
    ];

    /**
     * A háttér mindig kontrasztos a bőrtónussal: világos bőrhöz mély,
     * telített, sötét bőrhöz világos pasztell háttér.
     */
    private const array BACKGROUNDS = [
        'light' => ['#1F3A5F', '#2E4057', '#3D2C5C', '#1F4E4A', '#5B2A3C', '#2F3E46', '#40304F', '#23395B', '#4A3B2A', '#1B4332'],
        'dark' => ['#FDE2E4', '#E2ECE9', '#DFE7FD', '#FFF1C1', '#E8DFF5', '#D7F9F1', '#FCE1E4', '#E4F0D0', '#FFE5CC', '#DDEBF7'],
    ];

    private const array CLOTHES = ['#E76F51', '#2A9D8F', '#264653', '#E9C46A', '#8338EC', '#FF006E', '#3A86FF', '#06D6A0', '#F77F00', '#6D597A'];

    private const array EYES = ['dots', 'wink', 'hearts', 'googly', 'sunglasses', 'glasses', 'dizzy', 'happy', 'stars'];

    private const array MOUTHS = ['grin', 'tongue', 'o', 'smirk', 'laugh', 'buck', 'kiss'];

    public function generate(string $gender, string $tone, int $index): string
    {
        $skin = self::SKIN[$tone][$index % 5];
        $background = self::BACKGROUNDS[$tone][($index * 3 + ($gender === 'female' ? 1 : 0)) % count(self::BACKGROUNDS[$tone])];

        $body = $gender === 'male'
            ? $this->cheekyMale($skin, $tone, $index)
            : $this->cheekyFemale($skin, $tone, $index);

        $size = self::SIZE;
        $radius = $size / 2;

        return <<<SVG
            <svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {$size} {$size}" width="128" height="128"><mask id="avatar-mask"><rect width="{$size}" height="{$size}" rx="{$radius}" fill="#fff"/></mask><g mask="url(#avatar-mask)"><rect width="{$size}" height="{$size}" fill="{$background}"/>{$body}</g></svg>
            SVG;
    }

    private function cheekyMale(string $skin, string $tone, int $index): string
    {
        $shade = $this->mix($skin, '#000000', 0.12);
        $cap = $this->mix($skin, $tone === 'dark' ? '#B8465E' : '#E8697D', $tone === 'dark' ? 0.35 : 0.45);
        $rim = $this->mix($cap, '#000000', 0.15);
        $accessory = $index % 15;
        $eyes = self::EYES[($index * 2) % count(self::EYES)];
        $mouth = self::MOUTHS[($index * 3) % count(self::MOUTHS)];
        $accent = self::CLOTHES[($index * 2) % count(self::CLOTHES)];

        $behind = $accessory === 5
            ? '<path d="M112 110L60 250h160l-52-140Z" fill="'.$accent.'"/>'
            : '';

        $svg = $behind
            .'<circle cx="112" cy="234" r="30" fill="'.$shade.'"/><circle cx="168" cy="234" r="30" fill="'.$shade.'"/>'
            .'<rect x="108" y="88" width="64" height="150" rx="32" fill="'.$skin.'"/>'
            .'<ellipse cx="140" cy="96" rx="46" ry="36" fill="'.$cap.'"/>'
            .'<path d="M96 112c14 12 74 12 88 0" stroke="'.$rim.'" stroke-width="5" fill="none" stroke-linecap="round"/>'
            .'<ellipse cx="124" cy="80" rx="12" ry="6" transform="rotate(-20 124 80)" fill="#fff" opacity=".5"/>'
            .$this->blush(118, 162, 172, 0.7)
            .$this->eyes($eyes, 126, 154, 150, 0.7)
            .$this->mouth($mouth, 140, 186, 0.7);

        return $svg.match ($accessory) {
            0 => $this->bowTie(140, 222, $accent),
            1 => $this->partyHat(140, 62, $accent),
            2 => $this->crown(140, 64),
            3 => '<rect x="112" y="30" width="56" height="44" rx="4" fill="#222"/><rect x="92" y="68" width="96" height="10" rx="5" fill="#222"/><rect x="112" y="60" width="56" height="8" fill="'.$accent.'"/>',
            4 => '<rect x="94" y="84" width="92" height="14" rx="7" fill="'.$accent.'"/><rect x="94" y="89" width="92" height="4" fill="#fff" opacity=".7"/>',
            6 => '<path d="M120 170c6-6 14-6 20 0 6-6 14-6 20 0-6 4-14 6-20 2-6 4-14 2-20-2Z" fill="#3B2314"/>',
            7 => '<path d="M108 150c-20-10-30-26-26-40M172 150c20-10 30-26 26-40" stroke="'.$skin.'" stroke-width="10" fill="none" stroke-linecap="round"/><circle cx="82" cy="108" r="9" fill="'.$skin.'"/><circle cx="198" cy="108" r="9" fill="'.$skin.'"/>',
            8 => $this->heart(206, 64, 1.1, '#E63946'),
            9 => '<path d="M84 76c20-8 92-8 112 0l-12 10H96Z" fill="#8B5A2B"/><path d="M110 76c0-26 60-26 60 0Z" fill="#A0693A"/><rect x="110" y="70" width="60" height="6" fill="#5C3A1E"/>',
            10 => '<path d="M96 84c20-22 68-22 88 0l-4 10c-20-10-60-10-80 0Z" fill="#D62828"/><circle cx="186" cy="92" r="7" fill="#D62828"/><circle cx="118" cy="80" r="3" fill="#fff"/><circle cx="140" cy="76" r="3" fill="#fff"/><circle cx="162" cy="80" r="3" fill="#fff"/>',
            11 => '<path d="M188 120c4 8 4 14-2 16s-8-8 2-16Z" fill="#7EC8E3"/>',
            12 => '<path d="M112 238c10 8 46 8 56 0" stroke="#F4C430" stroke-width="6" fill="none"/><circle cx="140" cy="244" r="8" fill="#F4C430"/>',
            13 => $this->bowTie(140, 222, $accent).$this->partyHat(140, 62, self::CLOTHES[($index + 3) % count(self::CLOTHES)]),
            14 => '<text x="196" y="60" font-size="34" font-family="Arial, sans-serif" fill="#E63946">?!</text>',
            default => '',
        };
    }

    private function cheekyFemale(string $skin, string $tone, int $index): string
    {
        $inner = $this->mix($skin, $tone === 'dark' ? '#B8465E' : '#E8697D', $tone === 'dark' ? 0.4 : 0.5);
        // A legbelső rész bőrtónustól függetlenül mindig rózsaszín.
        $innermost = '#F48FA6';
        $accessory = $index % 15;
        $eyes = self::EYES[($index * 2 + 1) % count(self::EYES)];
        $mouth = self::MOUTHS[($index * 3 + 2) % count(self::MOUTHS)];
        $accent = self::CLOTHES[($index * 2 + 5) % count(self::CLOTHES)];

        $svg = '<path d="M140 46c84 40 84 166 0 208-84-42-84-168 0-208Z" fill="'.$skin.'"/>'
            .'<path d="M140 92c38 32 38 90 0 124-38-34-38-92 0-124Z" fill="'.$inner.'"/>'
            .'<path d="M140 104c24 26 24 72 0 98-24-26-24-72 0-98Z" fill="'.$innermost.'"/>'
            .$this->blush(96, 184, 160, 0.8)
            .$this->eyes($eyes, 128, 152, 142, 0.6)
            .$this->mouth($mouth, 140, 176, 0.6);

        if (in_array($eyes, ['dots', 'happy', 'wink', 'googly'], true)) {
            $svg .= '<path d="M120 134l-5-5M126 131l-2-6M154 131l2-6M160 134l5-5" stroke="#2D2D2D" stroke-width="2.5" stroke-linecap="round"/>';
        }

        return $svg.match ($accessory) {
            0 => $this->bow(140, 48, $accent),
            1 => $this->crown(140, 50),
            2 => $this->flower(92, 88, $accent),
            3 => '<circle cx="72" cy="170" r="10" stroke="#F4C430" stroke-width="4" fill="none"/><circle cx="208" cy="170" r="10" stroke="#F4C430" stroke-width="4" fill="none"/>',
            4 => $this->partyHat(140, 50, $accent),
            5 => '<path d="M98 232c20 18 64 18 84 0" stroke="#fff" stroke-width="3" fill="none" stroke-dasharray="1 9" stroke-linecap="round"/><path d="M98 232c20 18 64 18 84 0" stroke="#F5F5F5" stroke-width="9" fill="none" stroke-dasharray="0.1 14" stroke-linecap="round"/>',
            6 => $this->heart(204, 70, 1.2, '#E63946').$this->heart(76, 90, 0.7, '#FF6B81'),
            7 => '<path d="M92 76c24-26 72-26 96 0" stroke="'.$accent.'" stroke-width="12" fill="none" stroke-linecap="round"/>'.$this->bow(176, 62, $accent, 0.6),
            8 => '<path d="M62 70c30-30 126-30 156 0l-8 8c-26-18-114-18-140 0Z" fill="#F2D0A4"/><path d="M104 58c0-26 72-26 72 0Z" fill="#E8C28E"/><rect x="104" y="52" width="72" height="8" fill="'.$accent.'"/>',
            9 => $this->flower(92, 88, $accent).$this->flower(188, 88, self::CLOTHES[($index + 2) % count(self::CLOTHES)]),
            10 => '<path d="M112 56l10-14 10 12 8-16 8 16 10-12 10 14Z" fill="#E0E7FF" stroke="#A5B4FC" stroke-width="2"/><circle cx="140" cy="44" r="4" fill="#FF6B81"/>',
            11 => $this->bow(140, 48, $accent).'<circle cx="72" cy="170" r="6" fill="#F4C430"/><circle cx="208" cy="170" r="6" fill="#F4C430"/>',
            12 => '<text x="190" y="72" font-size="30" font-family="Arial, sans-serif" fill="#E63946">♥</text><text x="70" y="92" font-size="22" font-family="Arial, sans-serif" fill="#FF6B81">♥</text>',
            13 => $this->crown(140, 50).'<circle cx="72" cy="170" r="10" stroke="#F4C430" stroke-width="4" fill="none"/><circle cx="208" cy="170" r="10" stroke="#F4C430" stroke-width="4" fill="none"/>',
            14 => '<path d="M200 118c4 8 4 14-2 16s-8-8 2-16Z" fill="#7EC8E3"/>',
            default => '',
        };
    }

    private function eyes(string $variant, float $leftX, float $rightX, float $y, float $scale): string
    {
        $pieces = '';
        foreach ([$leftX, $rightX] as $side => $x) {
            $pieces .= $this->eye($variant, $x, $y, $scale, $side === 1);
        }

        if ($variant === 'sunglasses' || $variant === 'glasses') {
            $half = ($rightX - $leftX) / 2;
            $bridgeFrom = $leftX + 14 * $scale;
            $bridgeTo = $rightX - 14 * $scale;
            $pieces .= '<path d="M'.$bridgeFrom.' '.$y.'q'.($half - 14 * $scale).' -6 '.($bridgeTo - $bridgeFrom).' 0" stroke="#222" stroke-width="'.(4 * $scale).'" fill="none"/>';
        }

        return $pieces;
    }

    private function eye(string $variant, float $x, float $y, float $scale, bool $isRight): string
    {
        $s = fn (float $value): float => round($value * $scale, 2);

        return match ($variant) {
            'wink' => $isRight
                ? '<path d="M'.($x - $s(10)).' '.($y + $s(2)).'q'.$s(10).' '.$s(-9).' '.$s(20).' 0" stroke="#2D2D2D" stroke-width="'.$s(4).'" fill="none" stroke-linecap="round"/>'
                : $this->eye('dots', $x, $y, $scale, false),
            'hearts' => $this->heart($x, $y, 0.9 * $scale, '#E63946'),
            'googly' => '<circle cx="'.$x.'" cy="'.$y.'" r="'.$s(14).'" fill="#fff" stroke="#2D2D2D" stroke-width="'.$s(2).'"/><circle cx="'.($x + ($isRight ? $s(4) : $s(-3))).'" cy="'.($y + $s(4)).'" r="'.$s(6).'" fill="#2D2D2D"/>',
            'sunglasses' => '<rect x="'.($x - $s(16)).'" y="'.($y - $s(10)).'" width="'.$s(32).'" height="'.$s(22).'" rx="'.$s(8).'" fill="#1F1F1F"/><path d="M'.($x - $s(10)).' '.($y - $s(4)).'l'.$s(8).' 0" stroke="#fff" stroke-width="'.$s(3).'" opacity=".6"/>',
            'glasses' => '<circle cx="'.$x.'" cy="'.$y.'" r="'.$s(14).'" fill="#fff" fill-opacity=".35" stroke="#222" stroke-width="'.$s(4).'"/><circle cx="'.$x.'" cy="'.$y.'" r="'.$s(5).'" fill="#2D2D2D"/>',
            'dizzy' => '<path d="M'.($x - $s(7)).' '.($y - $s(7)).'l'.$s(14).' '.$s(14).'m0 '.$s(-14).'l'.$s(-14).' '.$s(14).'" stroke="#2D2D2D" stroke-width="'.$s(4).'" stroke-linecap="round"/>',
            'happy' => '<path d="M'.($x - $s(10)).' '.($y + $s(3)).'q'.$s(10).' '.$s(-12).' '.$s(20).' 0" stroke="#2D2D2D" stroke-width="'.$s(4).'" fill="none" stroke-linecap="round"/>',
            'stars' => '<path d="M'.$x.' '.($y - $s(11)).'l'.$s(3.2).' '.$s(7).' '.$s(7.6).' '.$s(.8).'-'.$s(5.6).' '.$s(5.2).' '.$s(1.6).' '.$s(7.5).'-'.$s(6.8).'-'.$s(3.8).'-'.$s(6.8).' '.$s(3.8).' '.$s(1.6).'-'.$s(7.5).'-'.$s(5.6).'-'.$s(5.2).' '.$s(7.6).'-'.$s(.8).'Z" fill="#F4C430" stroke="#C99A06" stroke-width="'.$s(1).'"/>',
            default => '<circle cx="'.$x.'" cy="'.$y.'" r="'.$s(7).'" fill="#2D2D2D"/><circle cx="'.($x + $s(2.5)).'" cy="'.($y - $s(2.5)).'" r="'.$s(2.2).'" fill="#fff"/>',
        };
    }

    private function mouth(string $variant, float $x, float $y, float $scale): string
    {
        $s = fn (float $value): float => round($value * $scale, 2);
        $grin = 'M'.($x - $s(25)).' '.($y - $s(6)).'Q'.$x.' '.($y + $s(30)).' '.($x + $s(25)).' '.($y - $s(6)).'Z';

        return match ($variant) {
            'tongue' => '<path d="'.$grin.'" fill="#7A1F2B"/><ellipse cx="'.($x + $s(4)).'" cy="'.($y + $s(10)).'" rx="'.$s(10).'" ry="'.$s(9).'" fill="#FF6B81"/>',
            'o' => '<ellipse cx="'.$x.'" cy="'.($y + $s(4)).'" rx="'.$s(9).'" ry="'.$s(11).'" fill="#7A1F2B"/>',
            'smirk' => '<path d="M'.($x - $s(16)).' '.($y + $s(2)).'q'.$s(18).' '.$s(10).' '.$s(32).' '.$s(-8).'" stroke="#7A1F2B" stroke-width="'.$s(5).'" fill="none" stroke-linecap="round"/>',
            'laugh' => '<path d="M'.($x - $s(28)).' '.($y - $s(8)).'h'.$s(56).'c0 '.$s(26).'-'.$s(14).' '.$s(38).'-'.$s(28).' '.$s(38).'s-'.$s(28).'-'.$s(12).'-'.$s(28).'-'.$s(38).'Z" fill="#7A1F2B"/><rect x="'.($x - $s(24)).'" y="'.($y - $s(8)).'" width="'.$s(48).'" height="'.$s(8).'" fill="#fff"/>',
            'buck' => '<path d="M'.($x - $s(18)).' '.$y.'q'.$s(18).' '.$s(14).' '.$s(36).' 0" stroke="#7A1F2B" stroke-width="'.$s(5).'" fill="none" stroke-linecap="round"/><rect x="'.($x - $s(7)).'" y="'.($y + $s(4)).'" width="'.$s(6).'" height="'.$s(9).'" fill="#fff" stroke="#ccc"/><rect x="'.($x + $s(1)).'" y="'.($y + $s(4)).'" width="'.$s(6).'" height="'.$s(9).'" fill="#fff" stroke="#ccc"/>',
            'kiss' => $this->heart($x, $y + $s(4), 0.55 * $scale, '#D62839'),
            default => '<path d="'.$grin.'" fill="#7A1F2B"/><path d="M'.($x - $s(22)).' '.($y - $s(5)).'Q'.$x.' '.($y + $s(6)).' '.($x + $s(22)).' '.($y - $s(5)).'Z" fill="#fff"/>',
        };
    }

    private function blush(float $leftX, float $rightX, float $y, float $scale = 1.0): string
    {
        $rx = 11 * $scale;
        $ry = 6 * $scale;

        return '<ellipse cx="'.$leftX.'" cy="'.$y.'" rx="'.$rx.'" ry="'.$ry.'" fill="#FF6B81" opacity=".35"/><ellipse cx="'.$rightX.'" cy="'.$y.'" rx="'.$rx.'" ry="'.$ry.'" fill="#FF6B81" opacity=".35"/>';
    }

    private function heart(float $x, float $y, float $scale, string $color): string
    {
        return '<path transform="translate('.$x.' '.$y.') scale('.round($scale, 3).')" d="M0 12C-14 2-16-8-9-12c4-3 8-1 9 3 1-4 5-6 9-3 7 4 5 14-9 24Z" fill="'.$color.'"/>';
    }

    private function bowTie(float $x, float $y, string $color): string
    {
        return '<path d="M'.$x.' '.$y.'l-22-12v24Zm0 0l22-12v24Z" fill="'.$color.'"/><circle cx="'.$x.'" cy="'.$y.'" r="5" fill="'.$this->mix($color, '#000000', 0.25).'"/>';
    }

    private function bow(float $x, float $y, string $color, float $scale = 1.0): string
    {
        return '<g transform="translate('.$x.' '.$y.') scale('.$scale.')"><path d="M0 0l-28-16v32Zm0 0l28-16v32Z" fill="'.$color.'"/><circle r="7" fill="'.$this->mix($color, '#000000', 0.25).'"/></g>';
    }

    private function partyHat(float $x, float $baseY, string $color): string
    {
        return '<path d="M'.($x - 26).' '.$baseY.'L'.$x.' '.($baseY - 52).'L'.($x + 26).' '.$baseY.'Z" fill="'.$color.'"/><path d="M'.($x - 16).' '.($baseY - 20).'l32 0M'.($x - 8).' '.($baseY - 38).'l16 0" stroke="#fff" stroke-width="5" opacity=".7"/><circle cx="'.$x.'" cy="'.($baseY - 54).'" r="7" fill="#F4C430"/>';
    }

    private function crown(float $x, float $baseY): string
    {
        return '<path d="M'.($x - 30).' '.$baseY.'l-4-30 16 14 18-22 18 22 16-14-4 30Z" fill="#F4C430" stroke="#C99A06" stroke-width="2"/><circle cx="'.$x.'" cy="'.($baseY - 10).'" r="4" fill="#E63946"/>';
    }

    private function flower(float $x, float $y, string $color): string
    {
        $petals = '';
        foreach ([0, 72, 144, 216, 288] as $angle) {
            $petals .= '<ellipse cx="0" cy="-11" rx="7" ry="11" transform="rotate('.$angle.')" fill="'.$color.'"/>';
        }

        return '<g transform="translate('.$x.' '.$y.')">'.$petals.'<circle r="6" fill="#F4C430"/></g>';
    }

    /**
     * Két hex szín lineáris keverése ($ratio a $to aránya).
     */
    private function mix(string $from, string $to, float $ratio): string
    {
        $fromRgb = sscanf($from, '#%02x%02x%02x');
        $toRgb = sscanf($to, '#%02x%02x%02x');

        return sprintf('#%02X%02X%02X', ...array_map(
            fn (int $a, int $b) => (int) round($a + ($b - $a) * $ratio),
            $fromRgb,
            $toRgb,
        ));
    }
}

<?php

namespace App\View\Components;

use App\Support\LocaleManager;
use Illuminate\Contracts\View\View;
use Illuminate\View\Component;

/**
 * A nyelvválasztó (<x-language-selector />): a támogatott nyelvek (config(
 * 'language-selector.locales')) legördülője, amit a SwitchLanguageController
 * dolgoz fel. A `compact` attribútummal kért kicsi, inline változat a
 * láblécben, az alap a Fiókom oldalon jelenik meg - lásd
 * resources/views/components/language-selector.blade.php.
 */
class LanguageSelector extends Component
{
    /**
     * @param  array<string, string>|null  $locales  kód => felirat; üresen a támogatott nyelvek
     */
    public function __construct(
        public ?string $action = null,
        public ?string $currentLocale = null,
        public ?array $locales = null,
        public string $method = 'POST',
    ) {
        $this->action ??= route('language.update');
        $this->currentLocale ??= app()->getLocale();
        $this->locales = $this->locales !== null && $this->locales !== []
            ? $this->locales
            : app(LocaleManager::class)->supportedLocales();
        $this->method = strtoupper($this->method);
    }

    public function render(): View
    {
        return view('components.language-selector');
    }
}

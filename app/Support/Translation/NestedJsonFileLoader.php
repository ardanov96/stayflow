<?php

declare(strict_types=1);

namespace App\Support\Translation;

use Illuminate\Support\Arr;
use Illuminate\Translation\FileLoader;

/**
 * Loads nested JSON locale files (shared with Vue I18n) as dot-notated keys.
 *
 * Laravel's stock FileLoader expects flat JSON maps, whereas Stayflow keeps
 * lang/<locale>.json and resources/js/locales/<locale>.json in the same nested
 * structure (checked by `npm run lint:i18n`). Flattening the decoded arrays
 * with Arr::dot() makes `__('email.reservation_cancelled_body')` resolve to
 * the translated copy in en, id, and zh.
 */
final class NestedJsonFileLoader extends FileLoader
{
    /**
     * @param  string  $locale
     * @return array<string, mixed>
     */
    protected function loadJsonPaths($locale): array
    {
        return Arr::dot(parent::loadJsonPaths($locale));
    }
}

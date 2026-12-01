<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Lang;
use Illuminate\Support\Facades\Validator;
use Tests\TestCase;

/**
 * `validation.*` matnlari uz va ru da to'liq bo'lishi shart: aks holda Laravel/Filament xatoda KALITNING O'ZINI
 * ("validation.before_or_equal") ko'rsatadi.
 */
class ValidationLangTest extends TestCase
{
    /** @return list<string> */
    private function frameworkKeys(): array
    {
        $en = require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php');
        unset($en['custom'], $en['attributes']);

        return array_keys(Arr::dot($en));
    }

    public function test_uz_and_ru_cover_every_framework_validation_key(): void
    {
        foreach (['uz', 'ru'] as $locale) {
            $own = require lang_path("$locale/validation.php");
            $missing = array_values(array_diff($this->frameworkKeys(), array_keys(Arr::dot($own))));

            $this->assertSame([], $missing, "lang/$locale/validation.php da yetishmayotgan kalitlar");
        }
    }

    public function test_every_message_keeps_the_same_placeholders_in_uz_and_ru(): void
    {
        $uz = Arr::dot(require lang_path('uz/validation.php'));
        $ru = Arr::dot(require lang_path('ru/validation.php'));

        foreach ($this->frameworkKeys() as $key) {
            preg_match_all('/:[a-z]+/', (string) $uz[$key], $a);
            preg_match_all('/:[a-z]+/', (string) $ru[$key], $b);
            $this->assertEqualsCanonicalizing($a[0], $b[0], "validation.$key: uz va ru da placeholderlar mos kelmaydi");
        }
    }

    public function test_before_or_equal_error_is_translated_and_uses_the_paid_at_attribute(): void
    {
        foreach (['uz' => "To'lov sanasi", 'ru' => 'Дата оплаты'] as $locale => $attribute) {
            app()->setLocale($locale);

            $validator = Validator::make(['paid_at' => '2030-01-01'], ['paid_at' => 'before_or_equal:2026-12-01']);
            $message = $validator->errors()->first('paid_at');

            $this->assertStringNotContainsString('validation.', $message);
            $this->assertStringContainsString($attribute, $message);
            $this->assertStringContainsString('2026-12-01', $message);
        }
    }

    public function test_default_locale_is_uz(): void
    {
        $this->assertSame('uz', config('app.locale'));
        $this->assertNotSame('validation.required', Lang::get('validation.required'));
    }
}

<?php

namespace Tests\Feature;

use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/** Deutsche Meldungen der Eingabeprüfung (#922): nie ein Schlüssel, nie ein englischer Text oder technischer Name. */
final class ValidationTextsTest extends TestCase
{
    public function test_jede_regel_von_laravel_hat_einen_deutschen_satz(): void
    {
        $rules = Arr::except(require base_path('vendor/laravel/framework/src/Illuminate/Translation/lang/en/validation.php'), ['custom', 'attributes']);
        $texts = Arr::dot(require lang_path('de/validation.php'));

        $this->assertSame([], array_keys(array_diff_key(Arr::dot($rules), $texts)), 'Regeln ohne deutschen Text in lang/de/validation.php');
        foreach ($texts as $rule => $text) {
            $this->assertMatchesRegularExpression('/^[A-ZÄÖÜ].+\.$/u', $text, $rule);
            // Platzhalter, die Laravel mit technischen Namen oder Werten füllt
            $this->assertDoesNotMatchRegularExpression('/:(attribute|other|values|date|format|encoding)\b|ß/iu', $text, $rule);
        }
    }

    /** @return array<string, array{string, string}> Sprache und Rückfall */
    public static function locales(): array
    {
        return ['Vorgabe' => ['', ''], 'wie .env.example' => ['de_CH', 'de'], 'deutsch' => ['de', 'de']];
    }

    #[DataProvider('locales')]
    public function test_pruefung_antwortet_deutsch(string $locale, string $fallback): void
    {
        if ($locale !== '') {
            app()->setLocale($locale);
            app()->setFallbackLocale($fallback);
        }
        $errors = Validator::make(
            ['email' => 'keine-adresse', 'name' => str_repeat('a', 5), 'born_on' => 'gestern?'],
            ['email' => ['email:rfc'], 'name' => ['string', 'max:3'], 'born_on' => ['date_format:Y-m-d'], 'phone' => ['required']],
        )->errors();

        $this->assertSame('Bitte eine gültige E-Mail-Adresse angeben, zum Beispiel name@schule.example.', $errors->first('email'));
        $this->assertSame('Bitte höchstens 3 Zeichen eingeben.', $errors->first('name'));
        $this->assertSame('Bitte ein gültiges Datum oder eine gültige Zeit angeben.', $errors->first('born_on'));
        $this->assertSame('Diese Angabe fehlt.', $errors->first('phone'));
    }
}

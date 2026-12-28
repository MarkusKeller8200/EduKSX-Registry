<?php

namespace Tests\Unit;

use App\Transition\Form\DocumentCode;
use PHPUnit\Framework\TestCase;

/**
 * Dokumentcode (#199, Auflagen 614, 617): Crockford-Zeichensatz, Prüfzeichen modulo 37, Vierergruppen, tolerante
 * Eingabe.
 */
final class DocumentCodeTest extends TestCase
{
    public function test_format_und_pruefzeichen(): void
    {
        $seen = [];
        for ($i = 0; $i < 300; $i++) {
            $code = DocumentCode::generate();
            // 11 Zeichen + Prüfzeichen, nur Ziffern und Buchstaben ohne I, L, O, U (kein Präfix, keine Dokumentart)
            $this->assertMatchesRegularExpression('/^[0-9A-HJKMNP-TV-Z]{12}$/', $code);
            $this->assertSame($code, DocumentCode::normalize($code));
            $seen[$code] = true;
        }
        $this->assertCount(300, $seen, 'zufällig, keine Wiederholung');
        $this->assertMatchesRegularExpression('/^[0-9A-Z]{4}-[0-9A-Z]{4}-[0-9A-Z]{4}$/', DocumentCode::format(DocumentCode::generate()));
    }

    public function test_pruefzeichen_nach_crockford(): void
    {
        // Wert 1 → Prüfzeichen 1; Wert 32 (00000000010) → 32 mod 37 = 32 → Zusatzzeichen «*»
        $this->assertSame('000000000011', DocumentCode::normalize('00000000001-1'));
        $this->assertSame('00000000010*', DocumentCode::normalize('0000-0000-010*'));
        $this->assertNull(DocumentCode::normalize('00000000010A'));
        // jeder Tippfehler in einem Zeichen ändert das Prüfzeichen
        $code = DocumentCode::generate();
        $typo = ($code[3] === '7' ? '8' : '7');
        $this->assertNull(DocumentCode::normalize(substr($code, 0, 3).$typo.substr($code, 4)));
        // vertauschte Nachbarn (ungleich) fallen auf
        if ($code[5] !== $code[6]) {
            $this->assertNull(DocumentCode::normalize(substr($code, 0, 5).$code[6].$code[5].substr($code, 7)));
        }
    }

    public function test_eingabe_tolerant(): void
    {
        $code = '000000000011';
        foreach (['0000-0000-0011', '0000 0000 0011', ' oooo-oooo-ooil ', 'OOOO OOOO OOLI', "0000\t0000_0011", '0000–0000–0011'] as $input) {
            $this->assertSame($code, DocumentCode::normalize($input), $input);
        }
        foreach (['', '0000-0000-001', '0000-0000-00111', 'ABCD-EFGH-JKMN'] as $input) {
            $this->assertNull(DocumentCode::normalize($input), $input);
        }
    }

    /** Mehrseitige Blätter (#825, Auflage 2200): der QR-Code nennt die Seite, der Code selbst bleibt gleich. */
    public function test_seitenzahl_nach_dem_code(): void
    {
        $code = '000000000011';
        foreach ([DocumentCode::withPage($code, 2), '0000-0000-0011/2', '000000000011-2'] as $input) {
            $this->assertSame([$code, 2], [DocumentCode::normalize($input), DocumentCode::page($input)], $input);
        }
        foreach ([$code, '0000-0000-0011', '0000000000112', '00000000001A/2', '000000000011/0'] as $input) {
            $this->assertNull(DocumentCode::page($input), $input);
        }
    }
}

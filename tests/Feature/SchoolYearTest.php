<?php

namespace Tests\Feature;

use App\Support\SchoolYear;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Inertia\Testing\AssertableInertia;
use Tests\TestCase;

/** Testfälle aus EduKSX-UI Guideline §6.1 (DS18, #56), gleich wie `formatSchoolYear()`/`schoolYearOf()` in `@eduksx/ui`. */
final class SchoolYearTest extends TestCase
{
    use RefreshDatabase;

    public function test_schreibweise_kurz_und_lang(): void
    {
        $this->assertSame("SJ\u{00A0}27/28", SchoolYear::format(2027));
        $this->assertSame("Schuljahr\u{00A0}2027/28", SchoolYear::format(2027, 'lang'));
        $this->assertSame("SJ\u{00A0}99/00", SchoolYear::format(2099));
        $this->assertSame("Schuljahr\u{00A0}2099/00", SchoolYear::format(2099, 'lang'));
    }

    public function test_startjahr_mit_stichtag(): void
    {
        $zh = new \DateTimeZone('Europe/Zurich');
        $this->assertSame(2026, SchoolYear::of(new \DateTimeImmutable('2027-07-31 12:00', $zh)));
        $this->assertSame(2027, SchoolYear::of(new \DateTimeImmutable('2027-08-01 00:00', $zh)));
        $this->assertSame(2027, SchoolYear::of(new \DateTimeImmutable('2028-01-15 12:00', $zh)));
        $this->assertSame(2026, SchoolYear::of(new \DateTimeImmutable('2027-08-10 12:00', $zh), 8, 16));
        $this->assertSame(2027, SchoolYear::of(new \DateTimeImmutable('2027-08-16 12:00', $zh), 8, 16));
        // Mitternacht in Zürich ist in UTC noch der Vortag
        $this->assertSame(2027, SchoolYear::of(new \DateTimeImmutable('2027-07-31 22:30', new \DateTimeZone('UTC'))));
    }

    public function test_stichtag_aus_der_einstellung(): void
    {
        $zh = new \DateTimeZone('Europe/Zurich');
        $this->assertSame(['month' => 8, 'day' => 1], SchoolYear::cutoff());

        config(['registry.school_year.cutoff' => '08-16']);
        $this->assertSame(['month' => 8, 'day' => 16], SchoolYear::cutoff());
        $this->assertSame(2026, SchoolYear::of(new \DateTimeImmutable('2027-08-10 12:00', $zh)));
        $this->assertSame(2027, SchoolYear::of(new \DateTimeImmutable('2027-08-16 12:00', $zh)));

        // Ungültige Angaben fallen auf den 1. August zurück
        foreach (['', '31-02', '02-30', 'August', '13-01'] as $invalid) {
            config(['registry.school_year.cutoff' => $invalid]);
            $this->assertSame(['month' => 8, 'day' => 1], SchoolYear::cutoff(), $invalid);
        }
    }

    public function test_kommendes_schuljahr_in_der_verwaltung(): void
    {
        $this->travelTo(new \DateTimeImmutable('2027-03-15 10:00', new \DateTimeZone('Europe/Zurich')));
        $this->assertSame(2026, SchoolYear::current());
        $this->travelTo(new \DateTimeImmutable('2027-09-01 10:00', new \DateTimeZone('Europe/Zurich')));
        $this->assertSame(2027, SchoolYear::current());
    }

    public function test_verwaltung_schlaegt_das_kommende_schuljahr_nach_stichtag_vor(): void
    {
        // Im Frühling 2027 wird die Einschulung für SJ 27/28 vorbereitet, nicht für SJ 28/29
        $this->travelTo(new \DateTimeImmutable('2027-03-15 10:00', new \DateTimeZone('Europe/Zurich')));
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/index')
            ->where('nextSchoolYear', 2027));
    }

    public function test_verwaltung_schlaegt_nach_dem_stichtag_das_folgende_schuljahr_vor(): void
    {
        $this->travelTo(new \DateTimeImmutable('2027-10-01 10:00', new \DateTimeZone('Europe/Zurich')));
        $this->signIn('admin');
        $this->get('/verwaltung/einschulungen')->assertOk()->assertInertia(fn (AssertableInertia $page) => $page
            ->component('verwaltung/runden/index')
            ->where('nextSchoolYear', 2028));
    }
}

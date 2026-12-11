<?php

namespace Tests\Feature;

use App\Models\SecondarySchoolHouseHead;
use App\Models\SecondTalkTeacher;
use App\Models\User;
use App\Transition\ClassAssignment\SecondarySchoolHouseHeads;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Inertia\Testing\AssertableInertia;
use RuntimeException;
use Tests\Concerns\ClassAssignmentFixtures;
use Tests\TestCase;

/**
 * Schulleitung je Sek-Schulhaus (#221, Kontrollpunkt 1.3, Auflagen 700–703). Nur erfundene Daten.
 */
final class SchoolHouseHeadsTest extends TestCase
{
    use ClassAssignmentFixtures, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->createClassAssignmentRound();
    }

    private function url(): string
    {
        return '/verwaltung/sek-schulhaeuser/'.$this->houseA->id.'/schulleitung';
    }

    private function headAccount(string $name, string $role = 'school_head'): User
    {
        return User::factory()->role($role)->create(['name' => $name]);
    }

    public function test_nur_konten_mit_rolle_schulleitung(): void
    {
        $head = $this->headAccount('Erfundene Schulleitung');
        $other = $this->headAccount('Erfundene Lehrperson', 'editor');
        foreach (['reader', 'editor', 'secretariat', 'special_needs'] as $role) {
            $this->signIn($role);
            $this->put($this->url(), ['user_ids' => [$head->id]])->assertForbidden();
        }

        $this->signIn('admin');
        $this->put($this->url(), ['user_ids' => [$other->id]])->assertSessionHasErrors('user_ids');
        $this->put($this->url(), ['user_ids' => ['nicht-uuid']])->assertSessionHasErrors('user_ids.0');
        $this->assertSame(0, SecondarySchoolHouseHead::query()->count());

        $this->put($this->url(), ['user_ids' => [$head->id]])->assertSessionHasNoErrors();
        $this->assertSame([$head->id], SecondarySchoolHouseHeads::for($this->houseA)->pluck('id')->all());
        $this->assertSame([], SecondarySchoolHouseHeads::for($this->houseB)->pluck('id')->all());

        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.heads.0.name', 'Erfundene Schulleitung')
            ->where('houses.0.heads.0.active', true)
            ->where('head_candidates', fn ($candidates): bool => collect($candidates)->pluck('id')->contains($head->id)
                && ! collect($candidates)->pluck('id')->contains($other->id)));

        // ersetzen und leeren
        $second = $this->headAccount('Erfundene Zweitleitung');
        $this->put($this->url(), ['user_ids' => [$second->id]])->assertSessionHasNoErrors();
        $this->assertSame([$second->id], SecondarySchoolHouseHeads::for($this->houseA)->pluck('id')->all());
        $this->put($this->url(), ['user_ids' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, SecondarySchoolHouseHead::query()->count());

        // Protokoll nur mit IDs (Auflage 703)
        $events = DB::table('security_events')->where('action', 'class_assignment.house_heads_changed')->pluck('details')->implode(' ');
        $this->assertStringNotContainsString('Erfundene', $events);
    }

    public function test_rolle_entzogen_zaehlt_nicht(): void
    {
        $head = $this->headAccount('Erfundene Schulleitung');
        $this->signIn('school_head');
        $this->put($this->url(), ['user_ids' => [$head->id]])->assertSessionHasNoErrors();

        $head->forceFill(['role' => 'editor'])->save();
        $this->assertCount(0, SecondarySchoolHouseHeads::for($this->houseA));
        $this->get('/verwaltung/einschulungen/'.$this->round->id.'/sek-klassen')->assertInertia(fn (AssertableInertia $page) => $page
            ->where('houses.0.heads.0.active', false));

        $head->forceFill(['role' => 'school_head', 'disabled_at' => now()])->save();
        $this->assertCount(0, SecondarySchoolHouseHeads::for($this->houseA));
    }

    public function test_archiviertes_schulhaus_ohne_zuordnung(): void
    {
        $head = $this->headAccount('Erfundene Leitung');
        $this->signIn('admin');
        $this->houseA->forceFill(['archived_at' => now()])->save();
        $this->put($this->url(), ['user_ids' => [$head->id]])->assertSessionHasErrors(['user_ids' => SecondarySchoolHouseHeads::ARCHIVED]);
        $this->assertSame(0, SecondarySchoolHouseHead::query()->count());
        // entfernen bleibt möglich
        $this->put($this->url(), ['user_ids' => []])->assertSessionHasNoErrors();
    }

    public function test_rueckbau_telefon_bricht_mit_daten_ab(): void
    {
        $teacher = new SecondTalkTeacher;
        $teacher->forceFill([
            'transition_round_id' => $this->round->id, 'name' => 'Erfundene Person', 'email' => 'person@example.org',
            'email_hash' => str_repeat('a', 64), 'phone' => '044 000 00 00', 'lock_version' => 1,
        ])->save();
        $migration = require base_path('database/migrations/2026_12_16_010200_add_contact_to_second_talk_teachers.php');
        $this->expectException(RuntimeException::class);
        $migration->down();
    }
}

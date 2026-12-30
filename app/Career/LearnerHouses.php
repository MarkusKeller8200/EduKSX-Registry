<?php

namespace App\Career;

use App\Access\AccountRights;
use App\Access\HouseScope;
use App\Models\CareerClassAssignment;
use App\Models\Learner;
use App\Models\SecondarySchoolHouse;
use App\Models\TransitionStudent;
use App\Models\User;
use App\Support\Organization;
use App\Support\SchoolYear;
use App\Transition\ClassAssignment\ClassAssignmentService;
use Carbon\CarbonImmutable;
use EduKSX\Core\Eloquent\StaleModel;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Schulhaus einer Person der Schullaufbahn von Hand (#805, U160, Auflagen 2460–2463): ab einem Datum setzen und korrigieren.
 *
 * - Nur, wer Personen der ganzen Schule erfasst (career_events.write); nie eine Schulleitung ({@see self::mayAssign()}).
 * - Niemand ordnet eine bestehende Person dem eigenen Schulhaus zu, auch nicht mit einer zweiten Rolle: Sonst öffnete sich, wer
 *   zugleich Schulleitung ist, selbst die sonderpädagogischen Massnahmen (H5, wie bei den Schulleitungen, Auflage 1552).
 * - Ein künftiger Wechsel gilt erst ab seinem Beginn: Das Schulhaus davor muss erfasst sein, jenes aus dem Übertritt hält die Zuordnung
 *   selbst fest. Was die Klasseneinteilung führt, lässt sich nur dort ändern, sonst überschriebe sie die Korrektur.
 * - Es gibt kein Löschen: Eine Person mit bestimmtem Schulhaus wird nie wieder für alle Schulleitungen sichtbar (Auflage 2172).
 * - Sicherheitsprotokoll nur mit Kennungen.
 */
final class LearnerHouses
{
    public const OWN = 'Dem eigenen Schulhaus können Sie niemanden zuordnen. Das macht eine andere Person der Schulverwaltung.';

    public const ASSIGNED = 'Dieses Schulhaus kommt aus der Klasseneinteilung. Bitte dort ändern oder einen späteren Beginn wählen.';

    /** Schulhäuser von Hand zuordnen? Mit einem einzigen Schulhaus gibt es nichts zuzuordnen. */
    public static function mayAssign(User $user): bool
    {
        return ! HouseScope::single() && AccountRights::has($user, 'career_events.write') && ! HouseScope::sight($user, 'career_events.write')->limited();
    }

    /**
     * Schulhäuser zur Wahl: alle aktiven.
     *
     * @return list<array{id: string, name: string}>
     */
    public static function choices(): array
    {
        return array_values(SecondarySchoolHouse::query()->ordered()->whereNull('archived_at')->get()
            ->map(fn (SecondarySchoolHouse $h): array => ['id' => $h->id, 'name' => $h->name])->all());
    }

    /**
     * Schulhaus ab $begin. Der Zeitraum davor endet am Vortag, ein späterer begrenzt den neuen.
     *
     * @param  bool  $new  Person wird gerade erfasst: Es gibt noch keine Angaben, die sich jemand öffnen könnte
     *
     * @throws ValidationException
     */
    public static function assign(Learner $learner, string $houseId, string $begin, User $user, bool $new = false): CareerClassAssignment
    {
        return DB::transaction(function () use ($learner, $houseId, $begin, $user, $new): CareerClassAssignment {
            self::lock($learner);
            $house = self::house($houseId);
            self::assertBegin($learner, $begin);
            if (! $new) {
                self::assertNotOwn($user, $house);
                self::assertNotAssigned($learner, $begin);
            }
            $origin = CareerClassAssignment::query()->where('learner_id', $learner->id)->exists() ? null : ClassAssignmentService::houseOfTransition($learner->id);
            if ($origin !== null && $origin['begin'] < $begin) {
                ClassAssignmentService::writeCareer($learner->id, $origin['begin'], $origin['house'], $origin['class'], null);
            }
            $before = self::neighbour($learner, $begin, true);
            $after = self::neighbour($learner, $begin, false);
            if (! $new && $before === null) {
                self::assertStarted($begin);
            }
            self::endBefore($before, $begin);
            $period = new CareerClassAssignment;
            $period->forceFill(['learner_id' => $learner->id, 'ends_on' => $after?->starts_on->copy()->subDay()->toDateString()]);
            self::write($period, $house, $begin, $user);
            self::log($learner, $period, $before->secondary_school_house_id ?? $origin['house']->id ?? null);

            return $period;
        }, 3);
    }

    /**
     * Schulhaus oder Beginn korrigieren. Die Klasse gehört zum bisherigen Schulhaus und fällt mit ihm weg.
     *
     * @throws ValidationException
     */
    public static function correct(Learner $learner, CareerClassAssignment $period, mixed $lockVersion, string $houseId, string $begin, User $user): void
    {
        DB::transaction(function () use ($learner, $period, $lockVersion, $houseId, $begin, $user): void {
            self::lock($learner);
            $period->refresh()->assertLockVersion($lockVersion);
            $old = $period->secondary_school_house_id;
            // das bisherige bleibt wählbar, auch wenn es archiviert ist: Nur der Beginn ändert sich
            $house = self::house($houseId, $old);
            $start = $period->starts_on->toDateString();
            if ($old !== $house->id) {
                self::assertNotOwn($user, $house);
            }
            self::assertNotAssigned($learner, $start);
            if ($begin !== $start) {
                self::assertBegin($learner, $begin, $period->id);
                $before = self::neighbour($learner, $start, true);
                $after = self::neighbour($learner, $start, false);
                if (($before !== null && $begin <= $before->starts_on->toDateString()) || ($after !== null && $begin >= $after->starts_on->toDateString())
                    || ($period->ends_on !== null && $begin > $period->ends_on->toDateString())) {
                    throw ValidationException::withMessages(['starts_on' => 'Der Beginn liegt im Zeitraum eines anderen Eintrags. Bitte zuerst jenen korrigieren.']);
                }
                if ($before === null && $start <= self::today()) {
                    self::assertStarted($begin);
                }
                // schliesst der frühere Zeitraum an, bleibt er ohne Lücke und ohne Überschneidung
                if ($before?->ends_on !== null && $before->ends_on->copy()->addDay()->toDateString() === $start) {
                    $before->forceFill(['ends_on' => CarbonImmutable::parse($begin)->subDay()->toDateString()])->save();
                }
                self::endBefore($before, $begin);
            }
            if ($old !== $house->id) {
                $period->forceFill(['class_name' => null]);
            }
            self::write($period, $house, $begin, $user);
            if ($old !== $house->id || $begin !== $start) {
                self::log($learner, $period, $old);
            }
        }, 3);
    }

    private static function write(CareerClassAssignment $period, SecondarySchoolHouse $house, string $begin, User $user): void
    {
        $period->forceFill([
            'school_year_start' => SchoolYear::of(CarbonImmutable::parse($begin, 'Europe/Zurich')),
            'starts_on' => $begin,
            'secondary_school_house_id' => $house->id,
            'school_house_name' => $house->name,
        ]);
        if ($period->isDirty()) {
            $period->forceFill(['recorded_by_id' => $user->id])->save();
        }
    }

    private static function log(Learner $learner, CareerClassAssignment $period, ?string $from): void
    {
        SecurityLog::record('career.house_changed', Organization::id(), [
            'learner_id' => $learner->id, 'assignment_id' => $period->id, 'from' => $from, 'to' => $period->secondary_school_house_id,
        ]);
    }

    private static function lock(Learner $learner): void
    {
        Learner::query()->whereKey($learner->id)->lockForUpdate()->first() ?? throw new StaleModel($learner);
    }

    /** @throws ValidationException unbekanntes oder archiviertes Schulhaus */
    private static function house(string $id, ?string $current = null): SecondarySchoolHouse
    {
        $house = SecondarySchoolHouse::query()->whereKey($id)->sharedLock()->first();
        if ($house === null || ($house->archived_at !== null && $house->id !== $current)) {
            throw ValidationException::withMessages(['house_id' => 'Dieses Schulhaus lässt sich nicht wählen. Bitte die Seite neu laden.']);
        }

        return $house;
    }

    /** @throws ValidationException */
    private static function assertBegin(Learner $learner, string $begin, ?string $except = null): void
    {
        if ($begin < $learner->born_on->toDateString()) {
            throw ValidationException::withMessages(['starts_on' => 'Das Datum liegt vor dem Geburtsdatum.']);
        }
        if (CareerClassAssignment::query()->where('learner_id', $learner->id)->whereDate('starts_on', $begin)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['starts_on' => 'Ab diesem Datum ist schon ein Schulhaus erfasst. Bitte jenen Eintrag korrigieren.']);
        }
    }

    /** @throws ValidationException */
    private static function assertNotOwn(User $user, SecondarySchoolHouse $house): void
    {
        if (in_array($house->id, HouseScope::housesOf($user), true)) {
            throw ValidationException::withMessages(['house_id' => self::OWN]);
        }
    }

    /** @throws ValidationException die Klasseneinteilung führt das Schulhaus ab diesem Datum */
    private static function assertNotAssigned(Learner $learner, string $begin): void
    {
        $assigned = TransitionStudent::query()->where('learner_id', $learner->id)->whereHas('classAssignment')->with('round')->get()
            ->contains(fn (TransitionStudent $s): bool => TransitionTakeover::schoolYearBegin($s->round)->toDateString() === $begin);
        if ($assigned) {
            throw ValidationException::withMessages(['house_id' => self::ASSIGNED]);
        }
    }

    /** @throws ValidationException ein künftiger Beginn ohne Schulhaus davor gälte sofort */
    private static function assertStarted(string $begin): void
    {
        if ($begin > self::today()) {
            throw ValidationException::withMessages(['starts_on' => 'Bis zu diesem Datum fehlt ein Schulhaus. Bitte zuerst das heutige Schulhaus zuordnen.']);
        }
    }

    private static function today(): string
    {
        return CarbonImmutable::now('Europe/Zurich')->toDateString();
    }

    private static function neighbour(Learner $learner, string $begin, bool $before): ?CareerClassAssignment
    {
        return CareerClassAssignment::query()->where('learner_id', $learner->id)->whereDate('starts_on', $before ? '<' : '>', $begin)
            ->orderBy('starts_on', $before ? 'desc' : 'asc')->first();
    }

    private static function endBefore(?CareerClassAssignment $before, string $begin): void
    {
        if ($before !== null && ($before->ends_on === null || $before->ends_on->toDateString() >= $begin)) {
            $before->forceFill(['ends_on' => CarbonImmutable::parse($begin)->subDay()->toDateString()])->save();
        }
    }
}

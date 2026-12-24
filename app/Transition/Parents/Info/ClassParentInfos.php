<?php

namespace App\Transition\Parents\Info;

use App\Models\ClassParentInfo;
use App\Models\TransitionClass;
use App\Models\TransitionRound;
use App\Models\TransitionStudent;
use App\Support\Organization;
use App\Support\RegistrySettings;
use App\Transition\Parents\Access\ParentAccessService;
use App\Transition\RoundLock;
use EduKSX\Core\Data\DataChanges;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Elterninfo der Klasse (#291 L5, #294 L8; Entscheide F1/F4 Markus 14.12.2026; Auflagen 1110, 1120–1122).
 *
 * - Betreff und Einleitung der Einladung frei formuliert (Klartext, Länge begrenzt); der feste Rahmen der Mail (Anrede,
 *   Link, Gültigkeit, Code-Hinweis, «nicht weiterleiten») kommt immer aus der Vorlage. Leer = Vorgabe.
 * - Freigabe der provisorischen Zuteilung je Klasse: wirkt nur, wenn der Elternzugang eingeschaltet ist UND der
 *   Systemschalter in den Haupteinstellungen (RegistrySettings::PARENT_PROVISIONAL) an ist. Sicherheitsprotokoll nur
 *   mit IDs.
 * - Gelöscht beim Abschluss der Einschulung (forgetRound) und mit Klasse bzw. Einschulung (cascade).
 */
final class ClassParentInfos
{
    public const MAX_SUBJECT = 120;

    public const MAX_INTRO = 1500;

    /** Darf die KLP die provisorische Zuteilung überhaupt freigeben (Elternzugang und Systemschalter an)? */
    public static function provisionalAllowed(): bool
    {
        return ParentAccessService::enabled() && RegistrySettings::parentProvisional();
    }

    public static function of(TransitionClass $class): ?ClassParentInfo
    {
        /** @var ClassParentInfo|null */
        return ClassParentInfo::query()->where('transition_class_id', $class->id)->first();
    }

    /** Sehen die Eltern dieses Kindes die provisorische Zuteilung (Schalter UND Freigabe der Klasse)? */
    public static function provisionalReleasedFor(TransitionStudent $student): bool
    {
        if (! self::provisionalAllowed() || $student->transition_class_id === null) {
            return false;
        }

        return ClassParentInfo::query()->where('transition_class_id', $student->transition_class_id)
            ->whereNotNull('provisional_released_at')->exists();
    }

    /**
     * Betreff und Einleitung der Einladung für diese Klasse; null = Vorgabe.
     *
     * @return array{subject: string|null, intro: string|null}
     */
    public static function texts(?string $classId): array
    {
        $info = $classId !== null ? ClassParentInfo::query()->where('transition_class_id', $classId)->first() : null;

        return [
            'subject' => self::clean($info?->subject),
            'intro' => self::clean($info?->intro),
        ];
    }

    /** @throws ValidationException */
    public function save(TransitionClass $class, ?string $subject, ?string $intro, int $lockVersion): ClassParentInfo
    {
        $subject = self::clean($subject);
        $intro = self::clean($intro);
        if ($subject !== null && (mb_strlen($subject) > self::MAX_SUBJECT || str_contains($subject, "\n"))) {
            throw ValidationException::withMessages(['subject' => 'Der Betreff darf höchstens '.self::MAX_SUBJECT.' Zeichen lang sein und keine Zeilenumbrüche enthalten.']);
        }
        if ($intro !== null && mb_strlen($intro) > self::MAX_INTRO) {
            throw ValidationException::withMessages(['intro' => 'Die Einleitung darf höchstens '.self::MAX_INTRO.' Zeichen lang sein.']);
        }

        return $this->write($class, $lockVersion, ['subject' => $subject, 'intro' => $intro], 'class_parent_info.saved');
    }

    /** @throws ValidationException */
    public function release(TransitionClass $class, bool $released, int $lockVersion): ClassParentInfo
    {
        if ($released && ! self::provisionalAllowed()) {
            throw ValidationException::withMessages(['released' => 'Die Schule hat diese Funktion in den Haupteinstellungen nicht eingeschaltet.']);
        }

        return $this->write($class, $lockVersion, ['provisional_released_at' => $released ? now() : null],
            $released ? 'class_parent_info.provisional_released' : 'class_parent_info.provisional_withdrawn');
    }

    /** Alle Freigaben zurücknehmen (Systemschalter ausgeschaltet, Auflage 1115); Sicherheitsprotokoll nur mit Anzahl. */
    public static function withdrawAll(): int
    {
        $count = 0;
        foreach (ClassParentInfo::query()->whereNotNull('provisional_released_at')->get() as $info) {
            $info->forceFill(['provisional_released_at' => null])->save();
            $count++;
        }
        if ($count > 0) {
            SecurityLog::record('class_parent_info.provisional_withdrawn_all', Organization::id(), ['count' => $count]);
        }

        return $count;
    }

    /** Elterninfos der Klassen einer Einschulung löschen (Abschluss); Anzahl. */
    public static function forgetRound(TransitionRound $round): int
    {
        return DB::transaction(function () use ($round): int {
            $deleted = ClassParentInfo::query()->where('transition_round_id', $round->id)->delete();
            if ($deleted > 0) {
                // am Modell vorbei gelöscht: Sammeleintrag in der Historie (nur Anzahl)
                DataChanges::write('class_parent_infos', $round->id, 'deleted', ['round_closed' => $deleted], $round->organization_id);
            }

            return $deleted;
        });
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     */
    private function write(TransitionClass $class, int $lockVersion, array $values, string $event): ClassParentInfo
    {
        try {
            return $this->writeLocked($class, $lockVersion, $values, $event);
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['lock_version' => 'Die Elterninfo wurde inzwischen geändert. Bitte die Seite neu laden.']);
        }
    }

    /**
     * @param  array<string, mixed>  $values
     *
     * @throws ValidationException
     * @throws UniqueConstraintViolationException erster Eintrag gleichzeitig angelegt
     */
    private function writeLocked(TransitionClass $class, int $lockVersion, array $values, string $event): ClassParentInfo
    {
        return DB::transaction(function () use ($class, $lockVersion, $values, $event): ClassParentInfo {
            RoundLock::assertAccessible($class->transition_round_id, 'lock_version');
            /** @var ClassParentInfo|null $info */
            $info = ClassParentInfo::query()->where('transition_class_id', $class->id)->lockForUpdate()->first();
            if (($info->lock_version ?? 0) !== $lockVersion) {
                throw ValidationException::withMessages(['lock_version' => 'Die Elterninfo wurde inzwischen geändert. Bitte die Seite neu laden.']);
            }
            $info ??= new ClassParentInfo;
            $info->forceFill(['transition_round_id' => $class->transition_round_id, 'transition_class_id' => $class->id] + $values)->save();
            SecurityLog::record($event, Organization::id(), ['transition_class_id' => $class->id]);

            return $info;
        });
    }

    private static function clean(?string $text): ?string
    {
        $text = trim(str_replace(["\r\n", "\r"], "\n", (string) $text));

        return $text === '' ? null : $text;
    }
}

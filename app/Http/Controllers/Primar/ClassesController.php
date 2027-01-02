<?php

namespace App\Http\Controllers\Primar;

use App\Http\Controllers\Controller;
use App\Models\AccessLink;
use App\Models\MunicipalityDelivery;
use App\Models\SendingSchool;
use App\Models\TransitionClass;
use App\Models\TransitionClassTeacher;
use App\Models\TransitionRound;
use App\Models\TransitionTeacher;
use App\Models\User;
use App\Transition\Access\TransitionAccesses;
use App\Transition\Access\TransitionCodes;
use App\Transition\Access\TransitionDepartures;
use App\Transition\Access\TransitionProposals;
use App\Transition\ClassStatus;
use App\Transition\Delivery\DeliveredState;
use App\Transition\Manual\ManualEntry;
use App\Transition\Manual\MunicipalityPeople;
use App\Transition\NameKey;
use EduKSX\Core\Eloquent\StaleModel;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Seite «Schulhäuser und Klassen» der Primar-Verwaltung je Einschulung (#180, Entscheid D1): Schulhäuser der Gemeinde,
 * Klassen der Einschulung und Klassenlehrpersonen von Hand erfassen und korrigieren – Ergebnis wie nach einem Import.
 * Gemeinde und Lieferauftrag aus dem Konto (sonst 404, Auflage 500); nach dem Abschluss nur lesen. LP anderer Gemeinden
 * werden nur zugeordnet, nie angezeigt oder geändert (Auflage 502). Löschen nur, solange nichts daran hängt
 * (Auflage 509). Die Notiz zur LP erscheint nur hier und bei der Verwaltung Sek mit Verwaltungsrecht (Auflage 505/506).
 */
class ClassesController extends Controller
{
    private const EMAIL_TAKEN = 'Diese Adresse gehört in dieser Einschulung schon zu einer anderen Lehrperson.';

    public function __construct(private readonly ManualEntry $entry) {}

    public function index(Request $request, TransitionRound $round, MunicipalityPeople $people): Response
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $classes = ManualEntry::classes($delivery)->with('teachers')->withCount('students')->get()
            ->sortBy(fn (TransitionClass $class): string => NameKey::normalize($class->name))->values();
        $schools = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)->orderBy('name')->get();
        $teachers = ManualEntry::teachers($delivery)->orderBy('family_name')->orderBy('given_name')->get();
        $ownIds = $teachers->pluck('id')->all();
        $links = AccessLink::query()->whereIn('transition_class_id', $classes->pluck('id'))->get();
        $invitedTeachers = AccessLink::query()->whereIn('transition_teacher_id', $ownIds)->distinct()->pluck('transition_teacher_id')->all();
        // Schulhäuser mit Klassen (auch anderer Einschulungen): nicht löschbar; mit Klassen anderer Einschulungen nicht umbenennbar
        $schoolsWithClasses = TransitionClass::query()->whereIn('sending_school_id', $schools->pluck('id'))
            ->get(['sending_school_id', 'transition_round_id'])->groupBy('sending_school_id');
        $classesOfTeacher = TransitionClassTeacher::query()->whereIn('transition_teacher_id', $ownIds)->get()->groupBy('transition_teacher_id');
        $classNames = $classes->mapWithKeys(fn (TransitionClass $c): array => [$c->id => $c->name]);

        $fixed = ManualEntry::fixed($delivery);
        // mit Zugängen über EduKSX-Ident zeigt die Gemeinde nie, ob eine Lehrperson einen Zugang hat (Auflage 1537)
        $neutral = $fixed || TransitionCodes::wanted();
        $lead = TransitionAccesses::lead($user, $round->id, $delivery->sending_municipality_id);
        $open = $lead === null ? [] : TransitionProposals::openFor($lead);

        ManualEntry::log('classes_read', $user, $delivery, ['classes' => $classes->count(), 'teachers' => count($ownIds)]);

        return Inertia::render('primar/klassen', [
            'round' => ['id' => $round->id, 'name' => $round->name],
            'municipality' => $delivery->municipality->name,
            'editable' => ManualEntry::editable($delivery),
            'expired' => $delivery->isExpired(),
            // nur ein eigener Abschluss, nicht der selbsttätige nach Ablauf der Frist
            'completed_on' => $delivery->completed_automatically ? null : $delivery->completed_at?->toDateString(),
            'schools' => $schools->map(fn (SendingSchool $school): array => [
                'id' => $school->id,
                'name' => $school->name,
                'deletable' => ! $schoolsWithClasses->has($school->id),
                'renamable' => $schoolsWithClasses->get($school->id, collect())->every(fn (TransitionClass $c): bool => $c->transition_round_id === $round->id),
                'classes' => $classes->where('sending_school_id', $school->id)->map(fn (TransitionClass $class): array => [
                    'id' => $class->id,
                    'name' => $class->name,
                    'students' => (int) $class->getAttribute('students_count'),
                    // steigt mit einem Link, darum nie, wenn die Klasse gesperrt ist (Auflage 2124)
                    'lock_version' => $fixed ? 0 : $class->lock_version,
                    // Ändern und Löschen nur offen und ohne Einladung (Auflage 509)
                    'deletable' => ! $fixed && $class->status === ClassStatus::Pending && ! $links->contains('transition_class_id', $class->id),
                    'teachers' => self::teacherRows($class, $links, $ownIds, $neutral, $fixed, $open),
                ])->values()->all(),
            ])->values()->all(),
            'teachers' => $teachers->map(fn (TransitionTeacher $teacher): array => [
                'id' => $teacher->id,
                'given_name' => $teacher->given_name,
                'family_name' => $teacher->family_name,
                'email' => $teacher->email,
                'phone' => $teacher->phone,
                'note' => $teacher->note,
                'lock_version' => $neutral ? self::stamp($teacher) : $teacher->lock_version,
                'invited' => ! $neutral && in_array($teacher->id, $invitedTeachers, true),
                'email_fixed' => $fixed || in_array($teacher->id, $invitedTeachers, true),
                // eigene Meldung der Gemeinde, sagt nichts über einen Zugang (Auflage 2655)
                'departed_on' => $teacher->departed_at?->toDateString(),
                'classes' => $classesOfTeacher->get($teacher->id, collect())
                    ->map(fn (TransitionClassTeacher $ct): ?string => $classNames->get($ct->transition_class_id))->filter()->sort()->values()->all(),
                'deletable' => ! $fixed && $teacher->departed_at === null && ! $classesOfTeacher->has($teacher->id) && ! in_array($teacher->id, $invitedTeachers, true),
            ])->values()->all(),
            // Kontakt für Einladungen zu den Gesprächen, erfasst je Schulhaus (Auflage 1595)
            'heads' => $people->headRows($delivery->municipality, $round->id),
            'domains' => ManualEntry::allowedDomains($delivery),
            // Zugang über EduKSX-Ident vorschlagen (#510): nur für die Leitung, erst nach dem Abschluss der Lieferung
            'proposing' => $lead === null ? null : ($delivery->isClosed() ? 'open' : 'after_completion'),
        ]);
    }

    public function storeSchool(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $name = $this->schoolName($request);
        $school = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($name): SendingSchool {
            $this->assertSchoolNameFree($delivery, $name);

            return ManualEntry::unique('name', 'Dieses Schulhaus gibt es in Ihrer Schulgemeinde schon.', fn (): SendingSchool => SendingSchool::query()->create([
                'sending_municipality_id' => $delivery->sending_municipality_id, 'name' => $name,
            ]));
        });
        ManualEntry::log('school_created', $user, $delivery, ['school_id' => $school->id]);

        return back()->with('status', 'Schulhaus erfasst.');
    }

    public function updateSchool(Request $request, TransitionRound $round, string $school): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::school($delivery, $school);
        $name = $this->schoolName($request);
        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $name, $round): void {
            if (TransitionClass::query()->where('sending_school_id', $target->id)->where('transition_round_id', '!=', $round->id)->exists()) {
                throw ValidationException::withMessages(['name' => 'Das Schulhaus gehört auch zu einer anderen Einschulung. Den Namen ändert dort die Sekundarschule.']);
            }
            $this->assertSchoolNameFree($delivery, $name, $target->id);
            $before = $target->name;
            ManualEntry::unique('name', 'Dieses Schulhaus gibt es in Ihrer Schulgemeinde schon.', fn () => $target->fill(['name' => $name])->save());
            self::delivered($delivery)?->renamedSchool($before, $target);
        });
        ManualEntry::log('school_updated', $user, $delivery, ['school_id' => $target->id, 'fields' => ['name']]);

        return back()->with('status', 'Schulhaus geändert.');
    }

    public function destroySchool(Request $request, TransitionRound $round, string $school): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::school($delivery, $school);
        $this->entry->write($user, $delivery, function () use ($target): void {
            if (TransitionClass::query()->where('sending_school_id', $target->id)->exists()) {
                throw ValidationException::withMessages(['school' => 'Das Schulhaus hat noch Klassen. Bitte zuerst die Klassen löschen.']);
            }
            $target->delete();
        });
        ManualEntry::log('school_deleted', $user, $delivery, ['school_id' => $target->id]);

        return back()->with('status', 'Schulhaus gelöscht.');
    }

    public function storeClass(Request $request, TransitionRound $round): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        [$name, $schoolId] = $this->classInput($request);
        $class = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($name, $schoolId, $round): TransitionClass {
            $school = $this->ownSchool($delivery, $schoolId);
            $this->assertClassNameFree($delivery, $school, $name);

            return ManualEntry::unique('name', 'Diese Klasse gibt es im Schulhaus schon.', fn (): TransitionClass => TransitionClass::query()->create([
                'transition_round_id' => $round->id, 'sending_school_id' => $school->id, 'name' => $name,
            ]));
        });
        ManualEntry::log('class_created', $user, $delivery, ['class_id' => $class->id]);

        return back()->with('status', 'Klasse '.$class->name.' erfasst.');
    }

    public function updateClass(Request $request, TransitionRound $round, string $class): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::transitionClass($delivery, $class);
        [$name, $schoolId] = $this->classInput($request);
        $fields = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $name, $schoolId, $request): array {
            ManualEntry::assertNotFixed($delivery, 'class');
            $fresh = TransitionClass::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $fresh->assertLockVersion($request->input('lock_version'));
            // nur offen und ohne Einladung; sonst ändert die Sek (Auflage 509)
            $locked = ManualEntry::classLocked($fresh);
            if ($locked !== null) {
                throw ValidationException::withMessages(['class' => $locked]);
            }
            $school = $this->ownSchool($delivery, $schoolId);
            $this->assertClassNameFree($delivery, $school, $name, $fresh->id);
            $before = DeliveredState::place($fresh);
            $fresh->fill(['name' => $name, 'sending_school_id' => $school->id]);
            $fields = array_values(array_intersect(array_keys($fresh->getDirty()), ['name', 'sending_school_id']));
            ManualEntry::unique('name', 'Diese Klasse gibt es im Schulhaus schon.', fn () => $fresh->save());
            if ($fields !== []) {
                self::delivered($delivery)?->renamedClass($before, DeliveredState::place($fresh->setRelation('school', $school)));
            }

            return $fields;
        });
        ManualEntry::log('class_updated', $user, $delivery, ['class_id' => $target->id, 'fields' => $fields]);

        return back()->with('status', 'Klasse '.$name.' gespeichert.');
    }

    /** Nur offene Klasse ohne Einladung (sonst Kaskade auf Zugänge und Versand); Kinder kommen auf «ohne Klasse». */
    public function destroyClass(Request $request, TransitionRound $round, string $class): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::transitionClass($delivery, $class);
        $students = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target): int {
            ManualEntry::assertNotFixed($delivery, 'class');
            $fresh = TransitionClass::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            $locked = ManualEntry::classLocked($fresh);
            if ($locked !== null) {
                throw ValidationException::withMessages(['class' => $locked]);
            }
            $students = $fresh->students()->count();
            self::delivered($delivery)?->renamedClass(DeliveredState::place($fresh), DeliveredState::place(null));
            $fresh->delete();

            return $students;
        });
        ManualEntry::log('class_deleted', $user, $delivery, ['class_id' => $target->id, 'students' => $students]);

        return back()->with('status', $students > 0
            ? sprintf('Klasse gelöscht. %d %s jetzt ohne Klasse.', $students, $students === 1 ? 'Kind ist' : 'Lernende sind')
            : 'Klasse gelöscht.');
    }

    /**
     * Lehrperson einer Klasse zuordnen: bestehende LP der Gemeinde oder neue LP. Gibt es die Adresse in der Einschulung
     * schon (auch bei einer anderen Gemeinde), wird nur zugeordnet – ohne Angaben zu zeigen oder zu ändern und mit
     * derselben neutralen Meldung (Auflage 502).
     */
    public function assignTeacher(Request $request, TransitionRound $round, string $class): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::transitionClass($delivery, $class);
        $teacherId = $request->input('teacher_id');
        $data = is_string($teacherId) && $teacherId !== ''
            ? $request->validate(['teacher_id' => ['required', 'string', 'uuid']])
            : $this->teacherInput($request, true);

        [$teacher, $created, $existing] = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($data, $target, $round): array {
            $created = false;
            $existing = false;
            if (isset($data['teacher_id'])) {
                $teacher = ManualEntry::teacher($delivery, (string) $data['teacher_id']);
            } else {
                $email = TransitionTeacher::normalizeEmail((string) $data['email']);
                $teacher = TransitionTeacher::query()->where('transition_round_id', $round->id)->where('email_normalized', $email)->first();
                if ($teacher instanceof TransitionTeacher) {
                    $existing = true;
                } else {
                    $error = ManualEntry::domainError($delivery, $email);
                    if ($error !== null) {
                        throw ValidationException::withMessages(['email' => $error]);
                    }
                    $teacher = ManualEntry::unique('email', self::EMAIL_TAKEN, fn (): TransitionTeacher => TransitionTeacher::query()->create([
                        'transition_round_id' => $round->id,
                        'sending_municipality_id' => $delivery->sending_municipality_id,
                        'given_name' => $data['given_name'],
                        'family_name' => $data['family_name'],
                        'email' => $email,
                        'phone' => $data['phone'] ?? null,
                        'note' => $data['note'] ?? null,
                    ]));
                    $created = true;
                }
            }
            // gleichzeitige Zuordnung derselben LP: Fehler am Feld statt Fehler 500
            ManualEntry::unique('teacher_id', 'Die Lehrperson wurde gerade zugeordnet. Bitte die Seite neu laden.',
                fn (): TransitionClassTeacher => TransitionClassTeacher::query()->firstOrCreate(['transition_class_id' => $target->id, 'transition_teacher_id' => $teacher->id]));

            return [$teacher, $created, $existing];
        });
        if ($created) {
            ManualEntry::log('teacher_created', $user, $delivery, ['teacher_id' => $teacher->id]);
        }
        ManualEntry::log('teacher_assigned', $user, $delivery, ['teacher_id' => $teacher->id, 'class_id' => $target->id]);

        return back()->with('status', $existing
            ? 'Eine Lehrperson mit dieser Adresse war schon erfasst. Sie wurde der Klasse zugeordnet; ihre Angaben bleiben unverändert.'
            : 'Lehrperson der Klasse '.$target->name.' zugeordnet.');
    }

    /** Aus der Klasse lösen; mit gültigem Zugang für diese Klasse nicht (den widerruft die Sek). */
    public function detachTeacher(Request $request, TransitionRound $round, string $class, string $teacher): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::transitionClass($delivery, $class);
        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $teacher): void {
            ManualEntry::assertNotFixed($delivery, 'teacher');
            $row = TransitionClassTeacher::query()->where('transition_class_id', $target->id)->where('transition_teacher_id', $teacher)->first();
            if (! $row instanceof TransitionClassTeacher) {
                abort(404);
            }
            if (TransitionDepartures::isReported($teacher) || AccessLink::query()->where('transition_class_id', $target->id)->where('transition_teacher_id', $teacher)->whereNull('revoked_at')->exists()) {
                throw ValidationException::withMessages(['teacher' => TransitionCodes::wanted() ? 'Diese Zuordnung ändert jetzt nur die Sekundarschule.' : 'Die Lehrperson ist für diese Klasse schon eingeladen. Den Zugang widerruft die Sekundarschule.']);
            }
            $row->delete();
        });
        ManualEntry::log('teacher_detached', $user, $delivery, ['teacher_id' => $teacher, 'class_id' => $target->id]);

        return back()->with('status', 'Lehrperson aus der Klasse '.$target->name.' gelöst.');
    }

    /** Lehrperson der Gemeinde ändern; nach einer Einladung ändert nur die Sek die Adresse (changeEmail). */
    public function updateTeacher(Request $request, TransitionRound $round, string $teacher): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::teacher($delivery, $teacher);
        $data = $this->teacherInput($request, false);
        $fields = $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target, $data, $request): array {
            $fresh = TransitionTeacher::query()->whereKey($target->id)->firstOrFail();
            if (ManualEntry::fixed($delivery) || TransitionCodes::wanted()) {
                $seen = $request->input('lock_version');
                if ($seen !== null && $seen !== '' && (int) $seen !== self::stamp($fresh)) {
                    throw new StaleModel($fresh);
                }
            } else {
                $fresh->assertLockVersion($request->input('lock_version'));
            }
            $email = isset($data['email']) ? TransitionTeacher::normalizeEmail((string) $data['email']) : $fresh->email_normalized;
            if ($email !== $fresh->email_normalized) {
                ManualEntry::assertNotFixed($delivery, 'email');
                if (ManualEntry::invited($fresh)) {
                    throw ValidationException::withMessages(['email' => TransitionCodes::wanted() ? 'Diese Adresse ändert jetzt nur die Sekundarschule.' : 'Die Lehrperson ist schon eingeladen. Die Adresse ändert jetzt nur die Sekundarschule.']);
                }
                if (TransitionTeacher::query()->where('transition_round_id', $fresh->transition_round_id)->where('email_normalized', $email)->exists()) {
                    throw ValidationException::withMessages(['email' => self::EMAIL_TAKEN]);
                }
                $error = ManualEntry::domainError($delivery, $email);
                if ($error !== null) {
                    throw ValidationException::withMessages(['email' => $error]);
                }
                $fresh->email = $email;
            }
            $fresh->fill([
                'given_name' => $data['given_name'], 'family_name' => $data['family_name'],
                'phone' => $data['phone'] ?? null, 'note' => $data['note'] ?? null,
            ]);
            // ältere LP ohne Gemeinde: an die Gemeinde binden (wie beim Import) – nur wenn sie keiner Klasse einer anderen
            // Gemeinde zugeordnet ist (Auflage 515); sonst wie fremde LP
            if ($fresh->sending_municipality_id === null) {
                if (ManualEntry::assignedElsewhere($delivery, $fresh)) {
                    abort(404);
                }
                $fresh->sending_municipality_id = $delivery->sending_municipality_id;
            }
            $fields = array_values(array_intersect(array_keys($fresh->getDirty()), ['given_name', 'family_name', 'phone', 'note', 'email']));
            ManualEntry::unique('email', self::EMAIL_TAKEN, fn () => $fresh->save());

            return $fields;
        });
        ManualEntry::log('teacher_updated', $user, $delivery, ['teacher_id' => $target->id, 'fields' => $fields]);

        return back()->with('status', 'Lehrperson gespeichert.');
    }

    /**
     * Stand der sichtbaren Angaben statt der Versionsnummer: Diese steigt auch, wenn die Lehrperson mit ihrem Link etwas speichert, und verriete der
     * Gemeinde den Zugang (Auflage 2124).
     */
    private static function stamp(TransitionTeacher $teacher): int
    {
        return crc32((string) json_encode([$teacher->given_name, $teacher->family_name, $teacher->email, $teacher->phone, $teacher->note]));
    }

    /** Nur ohne Klasse und ohne Einladung, unter Sperre geprüft (Auflage 509). */
    public function destroyTeacher(Request $request, TransitionRound $round, string $teacher): RedirectResponse
    {
        $user = $this->user($request);
        $delivery = ManualEntry::delivery($user, $round);
        $target = ManualEntry::teacher($delivery, $teacher);
        $this->entry->write($user, $delivery, function (MunicipalityDelivery $delivery) use ($target): void {
            ManualEntry::assertNotFixed($delivery, 'teacher');
            $fresh = TransitionTeacher::query()->whereKey($target->id)->lockForUpdate()->firstOrFail();
            if (TransitionClassTeacher::query()->where('transition_teacher_id', $fresh->id)->exists() || ManualEntry::invited($fresh) || $fresh->departed_at !== null) {
                throw ValidationException::withMessages(['teacher' => TransitionCodes::wanted() ? 'Diese Lehrperson lässt sich hier nicht löschen.' : 'Die Lehrperson ist noch einer Klasse zugeordnet oder schon eingeladen und lässt sich nicht löschen.']);
            }
            $fresh->delete();
        });
        ManualEntry::log('teacher_deleted', $user, $delivery, ['teacher_id' => $target->id]);

        return back()->with('status', 'Lehrperson gelöscht.');
    }

    private function schoolName(Request $request): string
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate(['name' => ['required', 'string', 'max:120']], [
            'name.required' => 'Bitte den Namen des Schulhauses angeben.',
            'name.max' => 'Der Name ist zu lang (höchstens 120 Zeichen).',
        ]);

        return (string) $data['name'];
    }

    /** @return array{0: string, 1: string} */
    private function classInput(Request $request): array
    {
        $request->merge(['name' => trim((string) $request->input('name'))]);
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'school_id' => ['required', 'string', 'uuid'],
        ], [
            'name.required' => 'Bitte die Bezeichnung der Klasse angeben.',
            'name.max' => 'Die Bezeichnung ist zu lang (höchstens 40 Zeichen).',
            'school_id.required' => 'Bitte ein Schulhaus wählen.',
            'school_id.uuid' => 'Bitte ein Schulhaus wählen.',
        ]);

        return [(string) $data['name'], (string) $data['school_id']];
    }

    /** @return array<string, string|null> */
    private function teacherInput(Request $request, bool $new): array
    {
        $request->merge(array_map(fn (mixed $v): mixed => is_string($v) ? trim($v) : $v, $request->only(['given_name', 'family_name', 'email', 'phone', 'note'])));
        /** @var array<string, string|null> $data */
        $data = $request->validate([
            'given_name' => ['required', 'string', 'max:100'],
            'family_name' => ['required', 'string', 'max:100'],
            'email' => [$new ? 'required' : 'nullable', 'string', 'email:rfc,filter', 'max:254'],
            'phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9 +()\/.\-]{3,40}$/'],
            'note' => ['nullable', 'string', 'max:200'],
        ], [
            'given_name.required' => 'Bitte den Vornamen angeben.',
            'family_name.required' => 'Bitte den Namen angeben.',
            'email.required' => 'Bitte die E-Mail-Adresse angeben. Mit ihr erhält die Lehrperson den Zugang zum Formular.',
            'email.email' => 'Bitte eine gültige E-Mail-Adresse angeben.',
            'phone.regex' => 'Bitte nur Ziffern, Leerzeichen und + ( ) / . - verwenden.',
            'note.max' => 'Die Notiz ist zu lang (höchstens 200 Zeichen).',
        ]);

        return array_map(fn (?string $v): ?string => $v === '' ? null : $v, $data);
    }

    private function ownSchool(MunicipalityDelivery $delivery, string $id): SendingSchool
    {
        $school = SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)->whereKey($id)->first();
        if (! $school instanceof SendingSchool) {
            throw ValidationException::withMessages(['school_id' => 'Bitte ein Schulhaus Ihrer Schulgemeinde wählen.']);
        }

        return $school;
    }

    private function assertSchoolNameFree(MunicipalityDelivery $delivery, string $name, ?string $except = null): void
    {
        if (SendingSchool::query()->where('sending_municipality_id', $delivery->sending_municipality_id)
            ->where('name_key', NameKey::normalize($name))->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['name' => 'Dieses Schulhaus gibt es in Ihrer Schulgemeinde schon.']);
        }
    }

    private function assertClassNameFree(MunicipalityDelivery $delivery, SendingSchool $school, string $name, ?string $except = null): void
    {
        if (TransitionClass::query()->where('transition_round_id', $delivery->transition_round_id)->where('sending_school_id', $school->id)
            ->where('name_key', NameKey::normalize($name))->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists()) {
            throw ValidationException::withMessages(['name' => 'Diese Klasse gibt es im Schulhaus schon.']);
        }
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        if (! $user instanceof User) {
            abort(403);
        }

        return $user;
    }

    /**
     * Lehrpersonen einer Klasse für die Seite; LP einer anderen Gemeinde ohne Name (Auflage 502).
     *
     * @param  Collection<int, AccessLink>  $links
     * @param  array<int, mixed>  $ownIds
     * @param  array<string, true>  $open  offene Vorschläge
     * @return array<int, array{id: string, name: string|null, own: bool, invited_on: string|null, detachable: bool, proposed: bool}>
     */
    private static function teacherRows(TransitionClass $class, Collection $links, array $ownIds, bool $neutral, bool $fixed, array $open): array
    {
        return $class->teachers->map(function (TransitionTeacher $teacher) use ($class, $links, $ownIds, $neutral, $fixed, $open): array {
            $classLinks = $links->where('transition_class_id', $class->id)->where('transition_teacher_id', $teacher->id);
            $sent = $classLinks->max(fn (AccessLink $l) => $l->sent_at?->toDateString());
            $own = in_array($teacher->id, $ownIds, true);

            return [
                'id' => $teacher->id,
                // LP einer anderen Gemeinde: weder Name noch Adresse (Auflage 502)
                'name' => $own ? trim($teacher->given_name.' '.$teacher->family_name) : null,
                'own' => $own,
                'invited_on' => is_string($sent) && ! $neutral ? $sent : null,
                'proposed' => isset($open[$class->id.'|'.$teacher->id]),
                'departed' => $own && $teacher->departed_at !== null,
                // mit Zugängen über EduKSX-Ident nie nach einem Link: Sonst zeigte der Austritt, ob es einen gab (Auflage 2655)
                'detachable' => ! $fixed && ($neutral ? ! $own || $teacher->departed_at === null : ! $classLinks->contains(fn (AccessLink $l): bool => $l->revoked_at === null)),
            ];
        })->values()->all();
    }

    private static function delivered(MunicipalityDelivery $delivery): ?DeliveredState
    {
        return DeliveredState::recording($delivery->transition_round_id, $delivery->sending_municipality_id);
    }
}

<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Mail\ParentInvitationMail;
use App\Models\TransitionClass;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Info\ClassParentInfos;
use App\Transition\Parents\Slots\ConversationSlots;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Elterninfo der eigenen Klasse (#291 L5, #294 L8; Entscheide F1/F4; Auflagen 1110, 1120–1122): Betreff und
 * Einleitung der Einladung speichern, provisorische Zuteilung für die Eltern freigeben bzw. zurücknehmen. Nur die KLP
 * der eigenen Klasse (Klasse aus dem Zugang, nie aus der Adresse), nur mit eingeschaltetem Elternzugang.
 */
class ParentInfoController extends Controller
{
    /**
     * @return array{subject: string, intro: string, lock_version: int, provisional_allowed: bool, provisional_released: bool, max_subject: int, max_intro: int, preview: array{subject: string, intro: string, blocks: list<array{type: string, runs: list<array{text: string, bold: bool, link: bool, intro: bool}>}>}}
     */
    public static function props(TransitionClass $class): array
    {
        $info = ClassParentInfos::of($class);

        return [
            'subject' => (string) $info?->subject,
            'intro' => (string) $info?->intro,
            'lock_version' => $info->lock_version ?? 0,
            'provisional_allowed' => ClassParentInfos::provisionalAllowed(),
            'provisional_released' => self::provisionalReleased($class),
            'max_subject' => ClassParentInfos::MAX_SUBJECT,
            'max_intro' => ClassParentInfos::MAX_INTRO,
            'preview' => self::preview($class),
        ];
    }

    /**
     * Vorschau der Einladung (#682) aus derselben Mail, die versendet wird: Vorlage der Schule, Signatur der Gemeinde und
     * Hinweise, mit erfundener Anrede und ohne echten Link. Die Stelle der Einleitung ist gekennzeichnet, damit die Seite
     * die Eingabe dort zeigt. `subject` und `intro` gelten bei leeren Feldern.
     *
     * @return array{subject: string, intro: string, blocks: list<array{type: string, runs: list<array{text: string, bold: bool, link: bool, intro: bool}>}>}
     */
    private static function preview(TransitionClass $class): array
    {
        $marker = '[[einleitung]]';
        $mail = new ParentInvitationMail('Vorname', 'https://beispiel.invalid/eltern', now()->addDays((int) config('registry.parents.link_max_days', 30))->setTimezone('Europe/Zurich')->format('d.m.Y'),
            null, false, ConversationSlots::freeCount($class) > 0, ['subject' => null, 'intro' => $marker],
            self::provisionalReleased($class));
        $mail->signedBy($class->sending_municipality_id);
        /** @var list<array{type: string, runs: list<array{text: string, bold: bool, link: string|null}>}> $blocks */
        $blocks = $mail->content()->with['blocks'];

        return [
            'subject' => (string) $mail->envelope()->subject,
            'intro' => ParentInvitationMail::INTRO,
            'blocks' => array_map(fn (array $block): array => ['type' => $block['type'], 'runs' => array_map(fn (array $run): array => [
                'text' => $run['link'] !== null ? 'Persönlicher Link zum Elternzugang' : $run['text'],
                'bold' => $run['bold'],
                'link' => $run['link'] !== null,
                'intro' => $run['text'] === $marker,
            ], $block['runs'])], $blocks),
        ];
    }

    private static function provisionalReleased(TransitionClass $class): bool
    {
        return ClassParentInfos::provisionalAllowed() && ClassParentInfos::of($class)?->provisional_released_at !== null;
    }

    public function update(Request $request, ClassParentInfos $infos): RedirectResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'subject' => ['nullable', 'string', 'max:'.ClassParentInfos::MAX_SUBJECT],
            'intro' => ['nullable', 'string', 'max:'.ClassParentInfos::MAX_INTRO],
        ], [
            'subject.max' => 'Der Betreff darf höchstens '.ClassParentInfos::MAX_SUBJECT.' Zeichen lang sein.',
            'intro.max' => 'Die Einleitung darf höchstens '.ClassParentInfos::MAX_INTRO.' Zeichen lang sein.',
        ]);
        $infos->save($class, $data['subject'] ?? null, $data['intro'] ?? null, (int) $data['lock_version']);

        return back()->with('status', 'Text der Einladung gespeichert.');
    }

    public function release(Request $request, ClassParentInfos $infos): RedirectResponse
    {
        $class = TransitionSession::access($request)->transitionClass();
        $data = $request->validate([
            'lock_version' => ['required', 'integer', 'min:0'],
            'released' => ['required', 'boolean'],
        ]);
        $released = (bool) $data['released'];
        $infos->release($class, $released, (int) $data['lock_version']);

        return back()->with('status', $released
            ? 'Die Eltern sehen die provisorische Zuteilung jetzt im Elternzugang.'
            : 'Die Eltern sehen die provisorische Zuteilung nicht mehr.');
    }
}

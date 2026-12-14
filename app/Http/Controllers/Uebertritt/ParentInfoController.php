<?php

namespace App\Http\Controllers\Uebertritt;

use App\Http\Controllers\Controller;
use App\Models\TransitionClass;
use App\Transition\Access\TransitionSession;
use App\Transition\Parents\Info\ClassParentInfos;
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
     * @return array{subject: string, intro: string, lock_version: int, provisional_allowed: bool, provisional_released: bool, max_subject: int, max_intro: int}
     */
    public static function props(TransitionClass $class): array
    {
        $info = ClassParentInfos::of($class);

        return [
            'subject' => (string) $info?->subject,
            'intro' => (string) $info?->intro,
            'lock_version' => $info->lock_version ?? 0,
            'provisional_allowed' => ClassParentInfos::provisionalAllowed(),
            'provisional_released' => ClassParentInfos::provisionalAllowed() && $info?->provisional_released_at !== null,
            'max_subject' => ClassParentInfos::MAX_SUBJECT,
            'max_intro' => ClassParentInfos::MAX_INTRO,
        ];
    }

    public function update(Request $request, ClassParentInfos $infos): RedirectResponse
    {
        $class = TransitionSession::link($request)->transitionClass;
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
        $class = TransitionSession::link($request)->transitionClass;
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

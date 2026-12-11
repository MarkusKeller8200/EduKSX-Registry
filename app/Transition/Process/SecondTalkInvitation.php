<?php

namespace App\Transition\Process;

use App\Mail\SecondTalkInvitationMail;
use App\Models\EmailDispatch;
use App\Models\SecondTalkPlan;
use App\Models\TransitionGuardian;
use App\Models\TransitionStudent;
use App\Support\MailRouting;
use App\Support\Organization;
use App\Support\RegistrySettings;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use TCPDF;
use Throwable;

/**
 * Einladung der Eltern zum Zweitgespräch (#230, Kontrollpunkt 25, Auflagen 723–729) durch Schulleitung bzw. Verwaltung
 * Sek (Recht second_talks.write und placement_decisions.read_sensitive):
 *
 * - Brief als PDF sofort: Kopf der Schule aus den Einstellungen, Anschrift «An die Eltern von …» mit Adresse des Kindes,
 *   Termin, Ort, Lehrperson der Sekundarschule, Kontakt. Keine Abteilung, kein Antrag, keine Elternerklärung. Das PDF
 *   wird nie gespeichert (Auflage 724).
 * - Voraussetzung: Planung mit Termin (second_talk_plans), Planung gilt noch (ZE1 «nicht einverstanden», Kind tritt ein).
 * - E-Mail an die erfassten Erziehungsberechtigten nur mit eingeschalteter Elternmail (ParentDecisionMail::enabled(),
 *   Vorgabe aus, erst nach den Mail-Auflagen 286/287/558; Auflage 725), sofort, je Person eine eigene Mail ohne Link
 *   und ohne Namen des Kindes (SecondTalkInvitationMail).
 * - Protokoll: Sicherheitsprotokoll second_talk_invitation.* nur mit IDs und Anzahl; Versandprotokoll
 *   «second_talk_invite» mit gekürzter Adresse, ohne Bezug zum Kind (Auflage 726).
 */
final class SecondTalkInvitation
{
    public const MESSAGE_TYPE = 'second_talk_invite';

    public const NO_DATE = 'Für dieses Kind ist noch kein Termin für das Zweitgespräch geplant.';

    public const NOT_ELIGIBLE = 'Die Planung entfällt: Die Eltern haben dem Zuteilungsentscheid 1 inzwischen zugestimmt oder das Kind tritt nicht in die Sekundarschule ein.';

    /** Planung mit Termin, die noch gilt; sonst Meldung. */
    public static function plan(TransitionStudent $student): SecondTalkPlan
    {
        $student->loadMissing(['placementDecisions', 'secondTalkPlan']);
        if (! SecondTalkPlanning::applies($student)) {
            throw ValidationException::withMessages(['invitation' => self::NOT_ELIGIBLE]);
        }
        $plan = $student->secondTalkPlan;
        if ($plan === null || $plan->scheduled_at === null) {
            throw ValidationException::withMessages(['invitation' => self::NO_DATE]);
        }

        return $plan;
    }

    /** Termin der Planung (nach plan() immer gesetzt). */
    private static function scheduledAt(SecondTalkPlan $plan): Carbon
    {
        $at = $plan->scheduled_at;
        if ($at === null) {
            throw ValidationException::withMessages(['invitation' => self::NO_DATE]);
        }

        return $at;
    }

    public static function scheduledLabel(Carbon $at): string
    {
        $local = $at->copy()->setTimezone('Europe/Zurich');
        $local->locale('de');

        return $local->isoFormat('dddd, D. MMMM YYYY').', '.$local->format('H:i').' Uhr';
    }

    /** Brief als PDF (nie gespeichert). */
    public function pdf(TransitionStudent $student): string
    {
        $plan = self::plan($student);
        $student->loadMissing(['guardians']);
        $school = RegistrySettings::school();

        $pdf = new TCPDF('P', 'mm', 'A4', true, 'UTF-8', false);
        $pdf->setPrintHeader(false);
        $pdf->setPrintFooter(false);
        $pdf->SetMargins(25, 20, 20);
        $pdf->SetAutoPageBreak(true, 20);
        $pdf->SetCreator('EduKSX-Registry');
        $pdf->SetAuthor('');
        $pdf->SetTitle('Einladung zum Gespräch zum Übertritt');
        $pdf->AddPage();

        // Kopf der Schule
        $pdf->SetFont('dejavusans', 'B', 11);
        $pdf->MultiCell(0, 0, $school['name'], 0, 'L');
        $pdf->SetFont('dejavusans', '', 9);
        $pdf->MultiCell(0, 0, implode("\n", array_filter([$school['office'], $school['street'], $school['locality'], trim($school['phone'].'  '.$school['email'])])), 0, 'L');

        // Anschrift (Fensterkuvert links)
        $pdf->SetY(50);
        $pdf->SetFont('dejavusans', '', 10);
        $names = $student->guardians->sortBy('position')
            ->map(fn (TransitionGuardian $g): string => trim(($g->first_name ?? '').' '.$g->last_name))
            ->filter()->values()->all();
        $address = array_filter([
            $names !== [] ? implode("\n", $names) : 'An die Eltern von',
            $names !== [] ? null : trim($student->given_name.' '.$student->family_name),
            $student->street_address,
            trim(($student->postal_code ?? '').' '.($student->locality ?? '')),
        ], fn (?string $line): bool => $line !== null && $line !== '');
        $pdf->MultiCell(85, 0, implode("\n", $address), 0, 'L');

        $pdf->SetY(95);
        $today = now('Europe/Zurich');
        $today->locale('de');
        $pdf->MultiCell(0, 0, trim(($school['locality'] !== '' ? $this->place($school['locality']).', ' : '').$today->isoFormat('D. MMMM YYYY')), 0, 'L');
        $pdf->Ln(8);
        $pdf->SetFont('dejavusans', 'B', 12);
        $pdf->MultiCell(0, 0, 'Einladung zum zweiten Gespräch zum Übertritt', 0, 'L');
        $pdf->Ln(4);
        $pdf->SetFont('dejavusans', '', 10);
        $child = trim($student->given_name.' '.$student->family_name);
        $pdf->MultiCell(0, 0, "Guten Tag\n\nWir laden Sie zum zweiten Gespräch zum Übertritt von {$child} in die Sekundarschule ein.", 0, 'L');
        $pdf->Ln(4);
        $rows = [
            'Termin' => self::scheduledLabel(self::scheduledAt($plan)),
            'Ort' => $plan->place ?? 'wird noch mitgeteilt',
            'Lehrperson Sekundarschule' => $plan->secondary_teacher_name,
            'Klasse' => trim($student->className().', '.$student->schoolName(), ', '),
        ];
        foreach ($rows as $label => $value) {
            $pdf->SetFont('dejavusans', 'B', 10);
            $pdf->Cell(55, 6, $label, 0, 0, 'L');
            $pdf->SetFont('dejavusans', '', 10);
            $pdf->MultiCell(0, 6, $value, 0, 'L');
        }
        $pdf->Ln(4);
        $pdf->MultiCell(0, 0, "Am Gespräch nehmen die Klassenlehrperson und eine Lehrperson der Sekundarschule teil. Ist der Termin nicht möglich, melden Sie sich bitte bei der Klassenlehrperson.\n\nFreundliche Grüsse\n\n".$school['name'], 0, 'L');

        SecurityLog::record('second_talk_invitation.pdf', Organization::id(), [
            'plan_id' => $plan->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
        ]);

        return (string) $pdf->Output('', 'S');
    }

    /**
     * Einladung per E-Mail an die erfassten Erziehungsberechtigten (nur mit eingeschalteter Elternmail).
     *
     * @return array{sent: int, failed: int}
     *
     * @throws ValidationException ausgeschaltet, kein Termin, entfällt oder keine Adresse
     */
    public function mail(TransitionStudent $student): array
    {
        if (! ParentDecisionMail::enabled()) {
            throw ValidationException::withMessages(['invitation' => 'Mails an Eltern sind ausgeschaltet.']);
        }
        $plan = self::plan($student);
        $student->loadMissing('guardians');
        $guardians = $student->guardians->filter(
            fn (TransitionGuardian $g): bool => $g->email !== null && filter_var($g->email, FILTER_VALIDATE_EMAIL) !== false,
        )->sortBy('position')->values();
        if ($guardians->isEmpty()) {
            throw ValidationException::withMessages(['invitation' => 'Für dieses Kind ist keine E-Mail-Adresse der Eltern erfasst.']);
        }
        $sent = 0;
        $failed = 0;
        foreach ($guardians as $guardian) {
            /** @var string $email */
            $email = $guardian->email;
            $mail = new SecondTalkInvitationMail(self::scheduledLabel(self::scheduledAt($plan)), $plan->place ?? 'wird noch mitgeteilt');
            try {
                Mail::to($email)->send($mail);
                $this->protocol($student, $email, 'sent', null, MailRouting::currentMailer($mail));
                $sent++;
            } catch (Throwable $e) {
                $this->protocol($student, $email, 'failed', Str::limit(class_basename($e), 60, ''));
                $failed++;
            }
        }
        SecurityLog::record('second_talk_invitation.mailed', Organization::id(), [
            'plan_id' => $plan->id,
            'student_id' => $student->id,
            'round_id' => $student->transition_round_id,
            'sent' => $sent,
            'failed' => $failed,
        ]);

        return ['sent' => $sent, 'failed' => $failed];
    }

    /** Ortsname aus «8000 Ort»: ohne Postleitzahl. */
    private function place(string $locality): string
    {
        return trim((string) preg_replace('/^\d{4}\s+/', '', $locality));
    }

    private function protocol(TransitionStudent $student, string $email, string $status, ?string $error = null, ?string $mailer = null): void
    {
        $dispatch = new EmailDispatch;
        $dispatch->forceFill([
            'organization_id' => $student->organization_id,
            'transition_round_id' => $student->transition_round_id,
            'access_link_id' => null,
            'message_type' => self::MESSAGE_TYPE,
            'recipient_email' => ParentDecisionMail::maskedAddress($email),
            'status' => $status,
            'mailer' => $status === 'sent' ? $mailer : null,
            'sent_at' => $status === 'sent' ? now() : null,
            'error_code' => $error,
        ])->save();
    }
}

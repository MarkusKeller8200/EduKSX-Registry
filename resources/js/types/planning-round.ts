import type { ScheduleCheck, ScheduleStep } from '@/lib/schedule-items';
import type { ScheduleFormData, ScheduleNotes } from '@/components/round-form';

/** Termin für Eltern (App\Transition\Parents\ParentDates) */
export type ParentDate = {
    key: string;
    label: string;
    from: string;
    to: string | null;
    place: string | null;
};

/** Einschulung auf der Seite «Vorbereitung und Planung» (TransitionRoundController::show). */
export type PlanningRound = {
    id: string;
    name: string;
    school_year_start: number;
    school_year: string;
    submission_due_on: string;
    second_submission_due_on: string | null;
    links_valid_until_on: string;
    placement_requests_due_on: string | null;
    reminder_days_before: number | null;
    status: string;
    status_label: string;
    /** Zugang der Gemeinden, Lehrpersonen und Eltern (#510) */
    access_ends_on: string;
    access_ended: boolean;
    /** nach dem Abschluss für Korrekturen wieder geöffnet, schliesst selbsttätig */
    reopened: boolean;
    /** gesperrt nach dem Zurückspielen einer Sicherung, bis der Stand bestätigt ist */
    held_since: string | null;
    held_backup_at: string | null;
    reopening_ends_on: string | null;
    last_access_on: string;
    lock_version: number;
    open_students_count: number | null;
    class_announcement_until: string | null;
    /** laufende digitale Unterschriften, ohne Rückseite (#513, Auflage 1527) */
    running_signatures_count: number;
    closed_at: string | null;
    schedule: Record<keyof ScheduleFormData, string | null>;
    schedule_hints: string[];
    /** interne Hinweise (#573): nur mit `transition_rounds.write` */
    schedule_notes?: ScheduleNotes;
    /** Termine in den Ferien oder am Wochenende, mit Bestätigung (#666) */
    schedule_checks: ScheduleCheck[];
    /** Schritt im Ablauf je Termin (#665) */
    schedule_steps: Record<string, ScheduleStep>;
    /** Termine auf der öffentlichen Seite für Eltern (#724) */
    parent_dates: {
        place: string | null;
        published_on: string | null;
        dates: ParentDate[];
    };
};

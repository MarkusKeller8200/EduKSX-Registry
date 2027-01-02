/** Rückmeldung der Eltern im Posteingang (App\Transition\Parents\Reports\ParentReportInbox). */
export type ParentMessage = {
    id: string;
    /** IDs der enthaltenen Felder; der Server entscheidet nur, was angezeigt war */
    items: string[];
    kind: 'person' | 'address' | 'phone' | 'email' | 'note' | 'second_guardian';
    /** Adresse ohne «/uebernehmen» bzw. «/verwerfen» */
    url: string;
    student_id: string;
    student: string;
    class_name: string;
    /** Art der Änderung, z. B. «E-Mail-Adresse» */
    label: string;
    /** betroffene erziehungsberechtigte Person mit Beziehung zum Kind; sonst betrifft es das Kind */
    person: string | null;
    relation: string | null;
    reported_on: string | null;
    /** Grund, warum «Übernehmen» nicht geht */
    blocked: string | null;
    /** weitere offene Meldungen zur Adresse desselben Kindes */
    related: string[];
    /** danach gleiche Anschrift wie das Kind oder die andere Person: Der Elternzugang zeigt mehr */
    reveals: boolean;
    /** zweite Person hat ihre Angaben mit Link und Code selbst eingetragen (#846) */
    invited: boolean;
    /** ohne Brief gesendet (#1046) */
    without_letter: boolean;
    changes: {
        field: string;
        label: string;
        current: string | null;
        reported: string | null;
    }[];
};

/** Entschiedene Meldung, ohne gemeldeten Wert */
export type DecidedMessage = Pick<
    ParentMessage,
    'id' | 'student' | 'class_name' | 'label' | 'person'
> & {
    decision: 'accepted' | 'rejected';
    decided_at: string | null;
    /** neue E-Mail-Adresse: Bestätigung durch die Person steht aus */
    waiting: boolean;
};

/** Offene Meldungen mit Auswahl und Entscheid, für beide Stile gleich (hooks/use-parent-messages) */
export type ParentMessages = {
    messages: ParentMessage[];
    current: ParentMessage | null;
    select: (id: string) => void;
    decide: (message: ParentMessage, accept: boolean) => void;
    /** alle Meldungen zum Kind dieser Meldung übernehmen */
    acceptAll: (message: ParentMessage) => void;
    busy: boolean;
};

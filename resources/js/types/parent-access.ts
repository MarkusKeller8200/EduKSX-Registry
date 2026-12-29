/** Stand eines Elternzugangs (App\Transition\Parents\Access\ParentAccessService::status) */
export type ParentAccessStatus = {
    state: string;
    label: string;
    has_email: boolean;
    masked_email: string | null;
    confirmed: boolean;
    confirmation_pending: boolean;
    link_active: boolean;
    link_valid_until: string | null;
    has_code: boolean;
    /** Anmeldung ohne Brief, mit Einmalcode auf Anforderung (#745) */
    without_letter: boolean;
    code_issued_on: string | null;
    /** die Verwaltung hat den geltenden Brief gedruckt (#916) */
    code_by_office: boolean;
    locked: boolean;
    no_access: boolean;
    no_delivery: boolean;
    last_used_on: string | null;
};

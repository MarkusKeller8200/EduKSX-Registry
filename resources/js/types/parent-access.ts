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
    code_issued_on: string | null;
    locked: boolean;
    no_access: boolean;
    no_delivery: boolean;
    last_used_on: string | null;
};

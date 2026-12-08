/** Angaben der Seiten Administration › Benutzer (#43). */
export type Account = {
    id: string;
    name: string;
    email: string;
    role: string;
    role_label: string;
    role_fixed: boolean;
    two_factor: boolean;
    disabled: boolean;
    last_login_on: string | null;
};

export type RoleRequestRow = {
    id: string;
    target_id: string;
    target_name: string;
    role_label: string;
    mandate_reference: string;
    requester_name: string;
    status: 'pending' | 'approved' | 'rejected' | 'expired';
    expires_at: string | null;
    can_approve: boolean;
    can_reject: boolean;
};

export type Option = { value: string; label: string };

export const REQUEST_STATUS: Record<RoleRequestRow['status'], string> = {
    pending: 'offen',
    approved: 'bestätigt',
    rejected: 'abgelehnt',
    expired: 'verfallen',
};

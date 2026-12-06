/** Stand der digitalen Unterschrift (#16): Unterzeichnende je Dokument ohne Adressen. */
export type SignatureSignee = {
    role: string;
    role_label: string;
    signed: boolean;
    declined: boolean;
};

export function SigneeList({ signees }: { signees: SignatureSignee[] }) {
    if (signees.length === 0) {
        return null;
    }

    return (
        <ul className="list-disc pl-5 text-sm">
            {signees.map((s, i) => (
                <li key={`${s.role}-${i}`}>
                    {s.role_label}:{' '}
                    {s.signed
                        ? 'unterschrieben'
                        : s.declined
                          ? 'abgelehnt'
                          : 'noch offen'}
                </li>
            ))}
        </ul>
    );
}

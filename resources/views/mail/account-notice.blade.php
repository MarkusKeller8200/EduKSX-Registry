Guten Tag {!! $accountName !!}

@if ($kind === 'email_changed')
Die E-Mail-Adresse Ihres Kontos für die Verwaltung Übertritt wurde durch die Administration geändert. Diese Mitteilung geht an Ihre bisherige Adresse. Alle Ihre Sitzungen wurden beendet.
@elseif ($kind === 'mfa_reset')
Der zweite Faktor Ihres Kontos wurde durch die Administration zurückgesetzt. Beim nächsten Anmelden richten Sie ihn neu ein. Alle Ihre Sitzungen wurden beendet.
@elseif ($kind === 'role_changed')
Die Rolle Ihres Kontos wurde durch die Administration geändert. Neue Rolle: {!! $roleLabel !!}.
@elseif ($kind === 'disabled')
Ihr Konto wurde durch die Administration gesperrt. Alle Ihre Sitzungen wurden beendet.
@elseif ($kind === 'enabled')
Ihr Konto wurde durch die Administration entsperrt. Sie können sich wieder anmelden.
@endif

War Ihnen diese Änderung nicht bekannt? Bitte melden Sie sich sofort bei: {!! $contact !!}

Freundliche Grüsse
{!! $school !!}

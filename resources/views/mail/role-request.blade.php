Guten Tag

@if ($kind === 'requested' && ($additionalRole ?? false))
Für das Konto {!! $accountName !!} wurde die Zusatzrolle «{!! $roleLabel !!}» beantragt (Auftrag {!! $mandateReference !!}). Die Hauptrolle bleibt. Eine zweite berechtigte Person muss den Antrag innert {{ $days }} Tagen bestätigen.
@elseif ($kind === 'requested')
Für das Konto {!! $accountName !!} wurde die Rolle «{!! $roleLabel !!}» beantragt (Auftrag {!! $mandateReference !!}). Eine zweite berechtigte Person muss den Antrag innert {{ $days }} Tagen bestätigen.
@elseif ($kind === 'approved')
Für das Konto {!! $accountName !!} wurde die Rolle «{!! $roleLabel !!}» bestätigt (Auftrag {!! $mandateReference !!}). Die Rolle gilt ab sofort.
@elseif ($kind === 'granted')
Dem Konto {!! $accountName !!} wurde die Zusatzrolle «{!! $roleLabel !!}» zugewiesen (Auftrag {!! $mandateReference !!}). Sie gilt ab sofort.
@elseif ($kind === 'withdrawn')
Dem Konto {!! $accountName !!} wurde die Zusatzrolle «{!! $roleLabel !!}» entzogen{!! $mandateReference !== '' ? ' (Auftrag '.$mandateReference.')' : '' !!}.
@elseif ($kind === 'revoked')
Dem Konto {!! $accountName !!} wurde die Rolle «{!! $roleLabel !!}» durch die Administration entzogen.
@elseif ($additionalRole ?? false)
Der Antrag auf die Zusatzrolle «{!! $roleLabel !!}» für das Konto {!! $accountName !!} wurde abgelehnt bzw. zurückgezogen (Auftrag {!! $mandateReference !!}).
@else
Der Antrag auf die Rolle «{!! $roleLabel !!}» für das Konto {!! $accountName !!} wurde abgelehnt bzw. zurückgezogen (Auftrag {!! $mandateReference !!}).
@endif

@if ($kind === 'revoked')
Diese Mitteilung geht an die Schulleitung der Sekundarschule; die Person erhält eine eigene Mitteilung.
@else
Diese Mitteilung geht an die Person und an die Schulleitung der Sekundarschule. War die Änderung nicht vereinbart, melden Sie sich bitte sofort bei der Schulleitung.
@endif

Freundliche Grüsse
{!! $school !!}

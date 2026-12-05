Guten Tag

@if ($kind === 'requested')
Für das Konto {!! $accountName !!} wurde die Rolle «{!! $roleLabel !!}» beantragt (Auftrag {!! $mandateReference !!}). Eine zweite berechtigte Person muss den Antrag innert 7 Tagen bestätigen.
@elseif ($kind === 'approved')
Für das Konto {!! $accountName !!} wurde die Rolle «{!! $roleLabel !!}» bestätigt (Auftrag {!! $mandateReference !!}). Die Rolle gilt ab sofort.
@else
Der Antrag auf die Rolle «{!! $roleLabel !!}» für das Konto {!! $accountName !!} wurde abgelehnt bzw. zurückgezogen (Auftrag {!! $mandateReference !!}).
@endif

Diese Mitteilung geht an die Person und an die Schulleitung der Sekundarschule. War die Änderung nicht vereinbart, melden Sie sich bitte sofort bei der Schulleitung.

Freundliche Grüsse
{!! $school !!}

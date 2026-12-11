{!! $greeting !!}

@if ($cancelled)
Der online gebuchte Gesprächstermin zum Übertritt in die Sekundarstufe ist abgesagt.

Bitte wählen Sie im Elternzugang einen neuen Termin oder wenden Sie sich an die Klassenlehrperson.
@else
Ihr Gesprächstermin zum Übertritt in die Sekundarstufe ist gebucht:
{!! $appointment !!}

Den Ort sehen Sie im Elternzugang. Bis {!! $changeHours !!} Stunden vor dem Termin können Sie ihn dort ändern oder absagen.
@endif

Bei Fragen wenden Sie sich bitte an die Klassenlehrperson.

Freundliche Grüsse
Ihre Schule

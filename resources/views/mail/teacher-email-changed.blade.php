@if ($recipient === 'office')
Guten Tag

Die E-Mail-Adresse der Klassenlehrperson {!! $teacherName !!}{!! $classesNote !!} wurde durch {!! $changedBy !!} geändert. Frühere Links gelten nicht mehr.@if ($newLinks > 0) Ein neuer Link ging an die neue Adresse.@endif

Diese Mitteilung enthält keinen Link. War die Änderung nicht vorgesehen, prüfen Sie sie bitte in der Verwaltung Übertritt.
@else
Guten Tag {!! $teacherName !!}

Die E-Mail-Adresse, unter der Sie die Übertrittsformulare{!! $classesNote !!} bearbeiten, wurde durch die Schulverwaltung geändert. Diese Mitteilung geht an Ihre bisherige Adresse. Links an diese Adresse gelten nicht mehr.

War Ihnen diese Änderung nicht bekannt? Bitte melden Sie sich sofort bei: {!! $contact !!}
@endif

Freundliche Grüsse
{!! $school !!}

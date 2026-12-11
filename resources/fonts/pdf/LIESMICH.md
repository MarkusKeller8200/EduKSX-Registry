# PDF-Schriften (TCPDF 7)

TCPDF 7 lädt Schriften über tc-lib-pdf-font und bringt keine fertigen Schriftdateien mehr mit. Die Formulare
(`App\Transition\Form\OverlayPdf`) brauchen nur DejaVu Sans, DejaVu Sans Mono (Dokumentcode) und Helvetica; die umgewandelten Dateien liegen hier,
`K_PATH_FONTS` zeigt darauf (`AppServiceProvider`). So braucht weder die CI noch das Docker-Image einen Schriften-Build.

- `dejavusans*`: DejaVu Sans 2.35 (Lizenz `LICENSE-dejavu`, Bitstream Vera und Arev).
- `dejavusansmono.*`: DejaVu Sans Mono 2.35, nur Normalschnitt, für den Dokumentcode (gleiche Lizenz).
- `helvetica*`: Metriken der 14 PDF-Standardschriften (Lizenz `LICENSE-core`, Adobe AFM), keine Schriftdatei.

Neu erzeugen: tc-lib-pdf-font `util/bulk_convert.php -i <Ordner mit dejavu/ und core/>` mit den Quellen aus
`tecnickcom/tc-font-mirror` (Version laut `util/composer.json`), dann die Dateien oben hierher kopieren.

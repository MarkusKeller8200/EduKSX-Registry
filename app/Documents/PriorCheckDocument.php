<?php

namespace App\Documents;

use App\Mail\Templates\MailTemplates;
use App\Models\PriorCheck;
use App\Models\SendingMunicipality;
use App\Support\Features;
use App\Support\RegistrySettings;
use Illuminate\Support\Str;

/**
 * Vorabkontrolle und Datenschutz-Folgenabschätzung (#1070, AD123): PDF und Word aus der Dokumentvorlage, den Angaben der Seite
 * «Vorabkontrolle», dem Betriebsvertrag und den erfassten Primarschulgemeinden. Entsteht jedes Mal neu; fehlt etwas, trägt es «Entwurf».
 */
final class PriorCheckDocument
{
    public function __construct(private readonly DocumentPdf $pdf = new DocumentPdf, private readonly DocumentDocx $docx = new DocumentDocx) {}

    /**
     * Gespeicherte Angaben, sonst Vorgaben.
     *
     * @return array<string, string>
     */
    public static function details(?PriorCheck $check = null): array
    {
        $stored = ($check ?? PriorCheck::current())->details;
        $details = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $details[$key] = (string) ($stored[$key] ?? ($stored === null ? $field['default'] ?? '' : ''));
        }

        return $details;
    }

    /** @return array<string, string> */
    public static function values(): array
    {
        $details = self::details();
        $values = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            $values[$key] = isset(PriorCheckFields::CHOICES[$field['type']]) ? (PriorCheckFields::CHOICES[$field['type']][$details[$key]] ?? '') : $details[$key];
        }
        foreach (array_keys(PriorCheckFields::DATA) as $key) {
            $values['vk_angabe_'.$key] = match ($details['vk_d_'.$key]) {
                'omit' => PriorCheckFields::OMITTED,
                'capture' => $details['vk_g_'.$key],
                default => '',
            };
        }
        $names = SendingMunicipality::query()->whereNull('archived_at')->orderBy('sort_order')->orderBy('name')->pluck('name')->all();
        $contract = OperatingContractDocument::details(OperatingContractDocument::contract());

        return MailTemplates::schoolValues() + array_intersect_key($contract, array_flip(PriorCheckFields::CONTRACT)) + $values + [
            'vk_gemeinden' => implode(', ', $names),
            'vk_gemeinden_zahl' => $names === [] ? '' : (string) count($names),
            'datum' => now('Europe/Zurich')->format('d.m.Y'),
        ];
    }

    /**
     * Was vor dem Einreichen fehlt: leere Angaben und offene Punkte der Vorlage.
     *
     * @return array{missing: list<string>, open: list<string>}
     */
    public static function problems(): array
    {
        $text = DocumentTemplates::text(DocumentTemplateCatalog::PRIOR_CHECK);

        // diese Funktionen bringen eigene Datenflüsse mit, die Ziffer 11 beschreiben muss
        $details = self::details();
        $described = ! in_array(trim($details['vk_eigene'], ' .'), ['', 'Keine eigenen Themen'], true);
        $used = array_filter(['vk_f_signatur', 'vk_f_eltern', 'vk_f_laufbahn'], fn (string $key): bool => $details[$key] === 'used');
        $own = $used === [] || $described ? [] : ['Eigene Themen: '.implode(', ', array_map(fn (string $key): string => PriorCheckFields::all()[$key]['label'], $used)).' beschreiben'];

        return [
            'missing' => [...$own, ...array_map(
                fn (string $name): string => DocumentTemplateCatalog::describe($name)[0].(in_array($name, PriorCheckFields::CONTRACT, true) ? ' (Betriebsvertrag)' : ''),
                DocumentTemplates::missing($text, self::values()),
            )],
            'open' => DocumentTemplates::openPoints($text),
        ];
    }

    public static function complete(): bool
    {
        return self::problems() === ['missing' => [], 'open' => []];
    }

    /**
     * Funktionen, die eingeschaltet sind, laut Vorabkontrolle aber nicht genutzt werden (2677).
     *
     * @return list<string>
     */
    public static function undeclared(): array
    {
        $details = self::details();
        $on = [
            'vk_f_signatur' => Features::deepsign() || Features::onsiteSignature() || RegistrySettings::signaturePlaceholders(),
            'vk_f_schnittstelle' => Features::escolaTransfer() || Features::enabled(Features::ESCOLA_LISTS),
            'vk_f_eltern' => config('registry.parents.enabled') === true,
            'vk_f_entscheidmail' => config('registry.parent_mail.enabled') === true,
            'vk_f_klassen' => Features::classAssignment(),
            'vk_f_laufbahn' => Features::career(),
        ];

        return array_map(
            fn (string $key): string => PriorCheckFields::all()[$key]['label'],
            array_keys(array_filter($on, fn (bool $enabled, string $key): bool => $enabled && $details[$key] === 'off', ARRAY_FILTER_USE_BOTH)),
        );
    }

    /**
     * Prüfwert über genutzte Funktionen und erfasste Angaben. Ändert sich eines davon, gelten Ergebnis und Auflagen nicht mehr (2669);
     * eine bessere Formulierung ändert nichts.
     */
    public static function scopeHash(): string
    {
        $details = self::details();
        $scope = [];
        foreach (PriorCheckFields::all() as $key => $field) {
            if (isset(PriorCheckFields::CHOICES[$field['type']])) {
                $scope[$key] = $details[$key];
            }
        }
        // leer = noch keine Antwort: Eine neue Frage aus einem Update sperrt erst, wenn die Schule sie beantwortet
        $scope = array_filter($scope, fn (string $choice): bool => $choice !== '');
        $undeclared = self::undeclared();
        if ($undeclared !== []) {
            $scope['undeclared'] = implode(',', $undeclared);
        }
        ksort($scope);

        return hash('sha256', (string) json_encode($scope));
    }

    public function bytes(string $format = 'pdf'): string
    {
        return $this->render(self::values(), ! self::complete(), $format);
    }

    /** Vorschau der gespeicherten Vorlage mit erfundenen Angaben und ohne Logo, immer als Entwurf. */
    public function example(): string
    {
        return $this->render(DocumentTemplates::exampleValues(DocumentTemplateCatalog::PRIOR_CHECK), true, example: true);
    }

    public static function filename(string $format = 'pdf'): string
    {
        $school = Str::slug(self::values()['schule'], '-', 'de');

        return 'Vorabkontrolle-Registry'.($school !== '' ? '-'.$school : '').'.'.$format;
    }

    /** @param  array<string, string>  $values */
    private function render(array $values, bool $draft, string $format = 'pdf', bool $example = false): string
    {
        $blocks = DocumentTemplates::blocks(DocumentTemplates::text(DocumentTemplateCatalog::PRIOR_CHECK), $values);
        $meta = [
            'title' => 'Vorabkontrolle EduKSX-Registry – '.$values['schule'],
            'sender' => $values['schule'],
            'footer' => 'Vorabkontrolle EduKSX-Registry, '.$values['datum'],
            'draft' => $draft,
            'parties' => [['name' => $values['traegerschaft'] ?: 'Schule', 'signers' => ['Name, Präsidium, Unterschrift', 'Name, Leitung Schulverwaltung, Unterschrift']]],
            'logo' => $example ? null : DocumentLogo::current(),
            'paper' => Letterhead::current($example ? $values : null),
        ];

        return $format === 'docx' ? $this->docx->render($blocks, $meta) : $this->pdf->render($blocks, $meta);
    }
}

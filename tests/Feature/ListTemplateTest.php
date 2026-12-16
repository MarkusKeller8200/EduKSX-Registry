<?php

namespace Tests\Feature;

use App\Transition\Import\ImportFields;
use App\Transition\Import\ListTemplate;
use Illuminate\Foundation\Testing\RefreshDatabase;
use OpenSpout\Reader\XLSX\Reader;
use Tests\TestCase;

/** Excel-Vorlage für die Liste der 6. Klassen (#327, U71, Auflage 1241): hinter der Anmeldung, ohne Daten. */
final class ListTemplateTest extends TestCase
{
    use RefreshDatabase;

    public function test_alle_spalten_werden_sicher_zugeordnet(): void
    {
        $headers = array_keys(ListTemplate::COLUMNS);
        $result = ImportFields::suggestWithCertainty($headers, null);
        $this->assertSame([], $result['uncertain']);
        $used = array_values(array_filter($result['map'], fn (?int $i): bool => $i !== null));
        sort($used);
        $this->assertSame(range(0, count($headers) - 1), $used, 'jede Spalte der Vorlage hat ein Zielfeld');
        foreach (['A_E-Mail', 'B_E-Mail'] as $column) {
            $this->assertContains(array_search($column, $headers, true), $used);
        }
        foreach ($headers as $header) {
            $this->assertFalse(ImportFields::isForbiddenColumn($header), $header);
        }
    }

    public function test_download_nur_angemeldet_mit_import_recht(): void
    {
        $this->get('/verwaltung/vorlage-liste.xlsx')->assertRedirect('/anmelden');
        $this->signIn('reader');
        $this->get('/verwaltung/vorlage-liste.xlsx')->assertForbidden();

        $this->signIn('editor');
        $response = $this->get('/verwaltung/vorlage-liste.xlsx')->assertOk();
        $this->assertStringContainsString(ListTemplate::FILE_NAME, (string) $response->headers->get('Content-Disposition'));

        $file = tempnam(sys_get_temp_dir(), 'vorlage');
        file_put_contents($file, (string) $response->getContent());
        $reader = new Reader;
        $reader->open($file);
        $sheets = [];
        $first = null;
        foreach ($reader->getSheetIterator() as $sheet) {
            $sheets[] = $sheet->getName();
            foreach ($sheet->getRowIterator() as $row) {
                $first ??= $row->toArray();
                break;
            }
        }
        $reader->close();
        unlink($file);
        $this->assertSame(['Liste', 'Anleitung'], $sheets);
        $this->assertSame(array_keys(ListTemplate::COLUMNS), $first);
    }
}

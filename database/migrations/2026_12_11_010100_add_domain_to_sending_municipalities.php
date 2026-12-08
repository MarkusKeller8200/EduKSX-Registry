<?php

use App\Access\AccountAdministration;
use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Schulen erfassen (#158): Domain der Primarschulgemeinde als eigenes Feld. Nur Adressen dieser Domain (oder einer
| Subdomain) erhalten ein Konto der Schulverwaltung Primarschule (Auflage 253). Additiv; bestehende Gemeinden erhalten
| die Domain ihrer Funktionsadresse, wenn sie keine Freemail-Domain ist. Nur Kleinbuchstaben, ohne «@».
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->string('domain', 253)->nullable();
        }, [
            'domain' => ['sending_municipalities_domain_check', '"domain" is null or (length("domain") between 3 and 253 and "domain" = lower("domain") and "domain" not like \'%@%\' and "domain" like \'%.%\')'],
        ]);

        DB::table('sending_municipalities')->whereNotNull('contact_email')->orderBy('id')->get(['id', 'contact_email'])
            ->each(function (object $row): void {
                $domain = strtolower(trim(substr(strrchr((string) $row->contact_email, '@') ?: '', 1)));
                if ($domain !== '' && str_contains($domain, '.') && ! in_array($domain, AccountAdministration::FREEMAIL_DOMAINS, true)) {
                    DB::table('sending_municipalities')->where('id', $row->id)->update(['domain' => $domain]);
                }
            });
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('domain');
        });
    }
};

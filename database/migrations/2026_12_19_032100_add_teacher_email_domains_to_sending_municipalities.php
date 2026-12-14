<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| E-Mail-Domains der Lehrpersonen je Primarschulgemeinde (#320, Wunsch Markus 14.12.2026): jede Schulgemeinde hat ihre
| eigene Domain, deshalb nicht mehr nur global in REGISTRY_TEACHER_EMAIL_DOMAINS. Kommagetrennte Liste in
| Kleinbuchstaben, ohne «@» und ohne Leerzeichen (die Anwendung prüft jede Domain). Additiv und nullable; leer = Domain
| der Gemeinde und der Funktionsadresse, ohne beides REGISTRY_TEACHER_EMAIL_DOMAINS (Rückfall).
*/
return new class extends Migration
{
    public function up(): void
    {
        StrictSchema::addColumns('sending_municipalities', function (Blueprint $t): void {
            $t->string('teacher_email_domains', 1000)->nullable();
        }, [
            'teacher_email_domains' => ['sending_municipalities_teacher_email_domains_check', '"teacher_email_domains" is null or ("teacher_email_domains" = lower("teacher_email_domains") and "teacher_email_domains" not like \'%@%\' and "teacher_email_domains" not like \'% %\' and "teacher_email_domains" like \'%.%\')'],
        ]);
    }

    public function down(): void
    {
        Schema::table('sending_municipalities', function (Blueprint $t): void {
            $t->dropColumn('teacher_email_domains');
        });
    }
};

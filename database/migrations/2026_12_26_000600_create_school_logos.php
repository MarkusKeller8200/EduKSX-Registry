<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Logo der Sekundarschule (#578): je Organisation höchstens eines, keine Personendaten. In der Datenbank, damit es
| Neustart, neues Image und die Sicherung (pg_dump bzw. sqlite3 .backup) übersteht; Dateien im Volume sind in der
| Sicherung nicht enthalten (docs/BETRIEB-SCHULE.md § 6). content = Bild als Base64 (für SQLite und PostgreSQL gleich),
| vom Server neu geschrieben. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('school_logos', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('mime', 20);
            $t->smallInteger('width');
            $t->smallInteger('height');
            $t->char('sha256', 64);
            $t->longText('content');
            $t->timestamps();
            $t->unique(['organization_id'], 'school_logos_organization_unique');
        });
        StrictSchema::harden('school_logos', [
            'school_logos_mime_check' => '"mime" in (\'image/png\', \'image/jpeg\')',
            'school_logos_size_check' => '"width" between 1 and 2000 and "height" between 1 and 2000',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('school_logos');
    }
};

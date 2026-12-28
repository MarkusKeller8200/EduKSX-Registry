<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Logos für Briefe und für die Signatur der Mails (#812), je für die Sekundarschule und jede Primarschulgemeinde. Das
| bestehende Logo der Schule gilt für Briefe und steht neu rechts oben. Schulgemeinden erhalten eine eigene Tabelle, damit
| Listen und Historie der Schulgemeinden das Bild nie laden; gelöscht mit der Schulgemeinde. Keine Personendaten. Additiv.
*/
return new class extends Migration
{
    private const PURPOSE = '"purpose" in (\'document\', \'mail\')';

    private const PLACEMENT = '"placement" in (\'right\', \'full\')';

    public function up(): void
    {
        StrictSchema::addColumns('school_logos', function (Blueprint $t): void {
            $t->string('purpose', 20)->default('document');
            $t->string('placement', 20)->default('right');
            $t->unique(['organization_id', 'purpose'], 'school_logos_purpose_unique');
        }, [
            'purpose' => ['school_logos_purpose_check', self::PURPOSE],
            'placement' => ['school_logos_placement_check', self::PLACEMENT],
        ]);
        Schema::table('school_logos', function (Blueprint $t): void {
            $t->dropUnique('school_logos_organization_unique');
        });

        Schema::create('sending_municipality_logos', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('sending_municipality_id');
            $t->string('purpose', 20);
            $t->string('placement', 20)->default('right');
            $t->string('mime', 20);
            $t->smallInteger('width');
            $t->smallInteger('height');
            $t->char('sha256', 64);
            $t->longText('content');
            $t->timestamps();
            $t->unique(['organization_id', 'sending_municipality_id', 'purpose'], 'sending_municipality_logos_unique');
            $t->foreign(['organization_id', 'sending_municipality_id'], 'sending_municipality_logos_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities')->cascadeOnDelete();
        });
        StrictSchema::harden('sending_municipality_logos', [
            'sending_municipality_logos_purpose_check' => self::PURPOSE,
            'sending_municipality_logos_placement_check' => self::PLACEMENT,
            'sending_municipality_logos_mime_check' => '"mime" in (\'image/png\', \'image/jpeg\')',
            'sending_municipality_logos_size_check' => '"width" between 1 and 2000 and "height" between 1 and 2000',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sending_municipality_logos');
        DB::table('school_logos')->where('purpose', '<>', 'document')->delete();
        Schema::table('school_logos', function (Blueprint $t): void {
            $t->unique(['organization_id'], 'school_logos_organization_unique');
            $t->dropUnique('school_logos_purpose_unique');
        });
        Schema::table('school_logos', function (Blueprint $t): void {
            $t->dropColumn(['purpose', 'placement']);
        });
    }
};

<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eigenes Bild je Primarschulgemeinde (#621, AD51, Auflagen 1660, 1661): höchstens eines, keine erkennbaren Personen. Wie
| school_logos in der Datenbank, damit es in der Sicherung enthalten ist; content = Bild als Base64, vom Server neu
| geschrieben. Eigene Tabelle, damit Listen und Historie der Schulgemeinden das Bild nie laden. Gelöscht mit der
| Schulgemeinde. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sending_municipality_images', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('sending_municipality_id');
            $t->string('mime', 20);
            $t->smallInteger('width');
            $t->smallInteger('height');
            $t->char('sha256', 64);
            $t->longText('content');
            $t->timestamps();
            $t->unique(['organization_id', 'sending_municipality_id'], 'sending_municipality_images_unique');
            $t->foreign(['organization_id', 'sending_municipality_id'], 'sending_municipality_images_municipality_fk')
                ->references(['organization_id', 'id'])->on('sending_municipalities')->cascadeOnDelete();
        });
        StrictSchema::harden('sending_municipality_images', [
            'sending_municipality_images_mime_check' => '"mime" in (\'image/png\', \'image/jpeg\')',
            'sending_municipality_images_size_check' => '"width" between 1 and 2000 and "height" between 1 and 2000',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('sending_municipality_images');
    }
};

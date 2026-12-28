<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eigenes Bild je Schulhaus der Sekundarschule (#720, Auflage 2160): höchstens eines, keine erkennbaren Personen. Aufbau wie
| sending_municipality_images: in der Datenbank (Sicherung), Base64, vom Server neu geschrieben, eigene Tabelle, damit Listen und
| Historie der Schulhäuser das Bild nie laden. Gelöscht mit dem Schulhaus. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('secondary_school_house_images', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('secondary_school_house_id');
            $t->string('mime', 20);
            $t->smallInteger('width');
            $t->smallInteger('height');
            $t->char('sha256', 64);
            $t->longText('content');
            $t->timestamps();
            $t->unique(['organization_id', 'secondary_school_house_id'], 'secondary_school_house_images_unique');
            $t->foreign(['organization_id', 'secondary_school_house_id'], 'secondary_school_house_images_house_fk')
                ->references(['organization_id', 'id'])->on('secondary_school_houses')->cascadeOnDelete();
        });
        StrictSchema::harden('secondary_school_house_images', [
            'secondary_school_house_images_mime_check' => '"mime" in (\'image/png\', \'image/jpeg\')',
            'secondary_school_house_images_size_check' => '"width" between 1 and 2000 and "height" between 1 and 2000',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('secondary_school_house_images');
    }
};

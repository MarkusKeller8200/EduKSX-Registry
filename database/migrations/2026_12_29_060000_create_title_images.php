<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Titelbilder austauschen (#932, Auflage 2330): eigene Bilder der Sekundarschule und je Seite die Wahl, eine Zeichnung (`motif`)
| oder ein eigenes Bild. Ohne Zeile gilt die Vorgabe aus resources/title-pages.json. Bilder wie bei school_logos als Base64 in
| der Datenbank, vom Server neu geschrieben, keine Personendaten. Mit dem Bild fällt auch die Wahl weg. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('title_images', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('name', 80);
            $t->string('mime', 20);
            $t->smallInteger('width');
            $t->smallInteger('height');
            $t->char('sha256', 64);
            $t->longText('content');
            $t->boolean('animated')->default(true);   // Schnee, Blüten, Samen oder Blätter der Jahreszeit darüber
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'title_images_organization_id_unique');
        });
        StrictSchema::harden('title_images', [
            'title_images_mime_check' => '"mime" in (\'image/png\', \'image/jpeg\')',
            'title_images_size_check' => '"width" between 1 and 2000 and "height" between 1 and 2000',
        ]);

        Schema::create('title_picture_choices', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('page', 40);
            $t->string('motif', 40)->nullable();
            $t->uuid('title_image_id')->nullable();
            $t->timestamps();
            $t->unique(['organization_id', 'page'], 'title_picture_choices_page_unique');
            $t->index(['organization_id', 'title_image_id'], 'title_picture_choices_image_index');
            $t->foreign(['organization_id', 'title_image_id'], 'title_picture_choices_image_fk')
                ->references(['organization_id', 'id'])->on('title_images')->cascadeOnDelete();
        });
        StrictSchema::harden('title_picture_choices', [
            'title_picture_choices_one_check' => '("motif" is null) <> ("title_image_id" is null)',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('title_picture_choices');
        Schema::dropIfExists('title_images');
    }
};

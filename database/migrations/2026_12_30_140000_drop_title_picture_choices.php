<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Unbenutzte Tabelle entfernen (#978): Die Wahl des Titelbilds je Seite steht seit #964 in den Einstellungen (`title_pictures.<Seite>`),
| übernommen mit 2026_12_30_100300. Keine Personendaten. Zurück entsteht die Tabelle leer; die Wahl bleibt beim Rückweg auf 0.9.0
| in den Einstellungen, weiter zurück ist sie verloren.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('title_picture_choices');
    }

    public function down(): void
    {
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
};

<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Standardwerte (#960): je angepasstem Wert der Standard, auf dem die Anpassung beruht. `base_*` leer = Grundlage unbekannt
| (angepasst vor #960). `seen_sha256` = Standard, den die Schule zuletzt gesehen hat; weicht der heutige ab, gibt es einen neuen.
| Nur Texte und Werte von EduKSX, nie jene der Schule; keine Personendaten. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standard_bases', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('kind', 40);
            $t->string('item_key', 120);
            $t->char('base_sha256', 64)->nullable();
            $t->longText('base_value')->nullable();
            $t->char('seen_sha256', 64);
            $t->timestamps();
            $t->unique(['organization_id', 'kind', 'item_key'], 'standard_bases_item_unique');
        });
        StrictSchema::harden('standard_bases', [
            'standard_bases_hash_check' => 'length("seen_sha256") = 64 and ("base_sha256" is null or length("base_sha256") = 64)',
            'standard_bases_value_check' => '"base_value" is null or "base_sha256" is not null',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('standard_bases');
    }
};

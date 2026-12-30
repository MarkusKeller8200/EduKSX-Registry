<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eildatei von EduKSX (#969): neuer Standard zwischen zwei Updates, signiert. Höchstens eine; die Signatur wird bei jedem Lesen geprüft,
| darum steht das signierte Verzeichnis unverändert da. Gilt für die ganze Installation wie `settings`, ohne Organisation. Nur Texte,
| Werte und Formulare von EduKSX, keine Personendaten. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('standard_packages', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->bigInteger('version')->unique('standard_packages_version_unique');
            $t->string('key_id', 40);
            $t->longText('manifest');
            $t->string('signature', 120);
            $t->timestamps();
        });
        StrictSchema::harden('standard_packages', ['standard_packages_version_check' => '"version" > 0']);

        Schema::create('standard_package_items', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->foreignUuid('standard_package_id')->constrained('standard_packages')->cascadeOnDelete();
            $t->string('item_key', 120);
            $t->longText('content');
            $t->unique(['standard_package_id', 'item_key'], 'standard_package_items_key_unique');
        });
        StrictSchema::harden('standard_package_items');
    }

    public function down(): void
    {
        Schema::dropIfExists('standard_package_items');
        Schema::dropIfExists('standard_packages');
    }
};

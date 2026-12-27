<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Eigene Korrespondenzvorlagen (#640, AD62, Auflagen 1752–1754) und frühere Fassungen aller Dokumentvorlagen (#642, AD64,
| Auflagen 1756, 1758). Den Text der mitgelieferten Vorlagen hält weiterhin `settings`; darum steht bei den Fassungen der
| Schlüssel der Vorlage, bei eigenen zusätzlich der Verweis, damit sie mit der Vorlage verschwinden. Wer geändert hat, steht
| nur im Sicherheitsprotokoll. Additiv.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('letter_templates', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('label', 100);
            $t->string('recipients', 120);
            $t->longText('body');
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'letter_templates_organization_id_unique');
            $t->unique(['organization_id', 'label'], 'letter_templates_label_unique');
        });
        StrictSchema::harden('letter_templates', [
            'letter_templates_label_check' => 'length("label") between 1 and 100',
            'letter_templates_recipients_check' => 'length("recipients") <= 120',
            'letter_templates_body_check' => 'length("body") between 1 and 30000',
        ]);

        Schema::create('document_template_versions', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->string('template_key', 60);
            $t->uuid('letter_template_id')->nullable();
            $t->longText('body');
            $t->timestamp('created_at');
            $t->foreign(['organization_id', 'letter_template_id'], 'document_template_versions_letter_template_fk')
                ->references(['organization_id', 'id'])->on('letter_templates')->cascadeOnDelete();
            $t->index(['organization_id', 'template_key', 'id'], 'document_template_versions_key_index');
            $t->index(['organization_id', 'letter_template_id'], 'document_template_versions_letter_template_index');
        });
        StrictSchema::harden('document_template_versions', [
            'document_template_versions_key_check' => 'length("template_key") between 1 and 60',
            'document_template_versions_own_check' => '("template_key" like \'eigene-%\') = ("letter_template_id" is not null)',
            'document_template_versions_body_check' => 'length("body") between 1 and 30000',
        ]);
    }

    public function down(): void
    {
        Schema::dropIfExists('document_template_versions');
        Schema::dropIfExists('letter_templates');
    }
};

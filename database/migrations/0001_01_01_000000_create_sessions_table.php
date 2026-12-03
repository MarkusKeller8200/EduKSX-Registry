<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Sitzungen der Oberfläche. Keine Tabelle «users»: Konten führt EduKSX-Ident (OIDC); registry speichert nur die
| Personenreferenz aus Core (ENTWURF-DATENMODELL W1). Fachtabellen folgen mit dem Konzept, STRICT über
| EduKSX\Core\Database\StrictSchema (DB-Standard A4).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->string('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
    }
};

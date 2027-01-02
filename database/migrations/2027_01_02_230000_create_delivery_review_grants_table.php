<?php

use EduKSX\Core\Database\StrictSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Freigabe geschützter Angaben im gelieferten Stand (#1031, DB-Standard RS12, Auflagen 2726–2728): je Konto und Lieferung höchstens ein
| offener Antrag oder eine wirksame Freigabe, zu zweit vergeben. groups: Liste aus ahv, special, origins, languages, export. Nur Kennungen
| und Geschäftsnummer. down() löscht nur diese Tabelle.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('delivery_review_grants', function (Blueprint $t): void {
            $t->uuid('id')->primary();
            $t->uuid('organization_id');
            $t->uuid('user_id');
            $t->uuid('municipality_delivery_id');
            $t->string('groups', 100);
            $t->string('mandate_reference', 50);
            $t->uuid('requested_by_id')->nullable();
            $t->string('status', 10)->default('pending');
            $t->uuid('decided_by_id')->nullable();
            $t->timestamp('decided_at')->nullable();
            $t->timestamp('expires_at');
            $t->timestamp('ended_at')->nullable();
            $t->string('end_reason', 20)->nullable();
            $t->integer('lock_version')->default(0);
            $t->timestamps();
            $t->unique(['organization_id', 'id'], 'delivery_review_grants_org_id_unique');
            $t->index(['organization_id', 'user_id', 'status'], 'delivery_review_grants_user_index');
            $t->index(['organization_id', 'municipality_delivery_id', 'status'], 'delivery_review_grants_delivery_index');
            $t->index('requested_by_id', 'delivery_review_grants_requested_by_index');
            $t->index('decided_by_id', 'delivery_review_grants_decided_by_index');
            $t->foreign(['organization_id', 'user_id'], 'delivery_review_grants_user_fk')
                ->references(['organization_id', 'id'])->on('users')->cascadeOnDelete();
            $t->foreign(['organization_id', 'municipality_delivery_id'], 'delivery_review_grants_delivery_fk')
                ->references(['organization_id', 'id'])->on('municipality_deliveries')->cascadeOnDelete();
            $t->foreign('requested_by_id', 'delivery_review_grants_requested_by_fk')->references('id')->on('users')->nullOnDelete();
            $t->foreign('decided_by_id', 'delivery_review_grants_decided_by_fk')->references('id')->on('users')->nullOnDelete();
        });
        StrictSchema::harden('delivery_review_grants', [
            'delivery_review_grants_status_check' => '"status" in (\'pending\', \'approved\', \'rejected\', \'expired\', \'ended\')',
            'delivery_review_grants_reference_check' => 'length("mandate_reference") between 1 and 50',
            'delivery_review_grants_requester_check' => '"requested_by_id" <> "user_id"',
            'delivery_review_grants_decider_check' => '"decided_by_id" is null or ("decided_by_id" <> "requested_by_id" and "decided_by_id" <> "user_id")',
            'delivery_review_grants_decided_check' => '("status" = \'pending\') = ("decided_at" is null)',
            'delivery_review_grants_ended_check' => '("status" = \'ended\') = ("ended_at" is not null)',
        ]);
        DB::statement('create unique index "delivery_review_grants_open_unique" on "delivery_review_grants" ("organization_id", "user_id", "municipality_delivery_id") where "status" in (\'pending\', \'approved\')');
    }

    public function down(): void
    {
        Schema::dropIfExists('delivery_review_grants');
    }
};

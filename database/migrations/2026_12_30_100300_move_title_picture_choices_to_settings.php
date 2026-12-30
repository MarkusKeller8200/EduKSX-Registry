<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
| Titelbilder als Standardwerte (#964): Die Wahl je Seite steht neu als Einstellung `title_pictures.<Seite>`, die Zeichnung oder
| `image:<ID>`. Übernimmt die bisherigen Zeilen; `title_picture_choices` bleibt eine Version lang unbenutzt stehen, damit ein
| Rückweg auf die vorige Version möglich ist. Beliebig oft ausführbar. Keine Personendaten.
*/
return new class extends Migration
{
    public function up(): void
    {
        foreach (DB::table('title_picture_choices')->orderBy('created_at')->orderBy('id')->get() as $row) {
            DB::table('settings')->insertOrIgnore([
                'key' => 'title_pictures.'.$row->page,
                'value' => json_encode($row->motif ?? 'image:'.$row->title_image_id),
                'updated_at' => $row->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        DB::table('settings')->where('key', 'like', 'title_pictures.%')->delete();
    }
};

<?php

namespace App\Models;

use App\Models\Concerns\BelongsToOrganization;
use App\Support\TitlePictures;
use EduKSX\Core\Data\RecordsDataChanges;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Von der Vorgabe abweichendes Titelbild einer Seite (#932): eine Zeichnung oder ein eigenes Bild. Seiten und Zeichnungen
 * stehen in {@see TitlePictures}.
 *
 * @property string $id
 * @property string $organization_id
 * @property string $page
 * @property string|null $motif
 * @property string|null $title_image_id
 */
class TitlePictureChoice extends Model
{
    use BelongsToOrganization, HasUuids, RecordsDataChanges;

    /** @var list<string> */
    protected $fillable = ['page', 'motif', 'title_image_id'];
}

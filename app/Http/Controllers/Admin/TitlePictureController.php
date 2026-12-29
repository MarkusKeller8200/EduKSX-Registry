<?php

namespace App\Http\Controllers\Admin;

use App\Access\AccountRights;
use App\Http\Controllers\Concerns\HandlesOwnPicture;
use App\Http\Controllers\Controller;
use App\Models\TitleImage;
use App\Models\TitlePictureChoice;
use App\Models\User;
use App\Support\Organization;
use App\Support\TitlePictures;
use EduKSX\Core\Security\SecurityLog;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response as HttpResponse;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Administration › Titelbilder (#655, #932): ansehen mit «Administration öffnen», austauschen mit `settings.write` und frischem
 * zweitem Faktor (Route). Im Sicherheitsprotokoll Seiten und IDs, nie der Bildinhalt (Auflage 2330).
 */
class TitlePictureController extends Controller
{
    use HandlesOwnPicture;

    public function index(Request $request): Response
    {
        return Inertia::render('admin/titelbilder', [
            'images' => TitleImage::query()
                // ohne das Recht zu ändern nur Bilder, die eine Seite zeigt: die anderen liefert `image` nicht aus
                ->when(! self::mayEdit($request), fn (Builder $query) => $query->whereIn('id', TitlePictureChoice::query()->whereNotNull('title_image_id')->select('title_image_id')))
                ->orderBy('name')->orderBy('id')->get(['id', 'name', 'sha256', 'animated'])
                ->map(fn (TitleImage $image): array => ['id' => $image->id, 'name' => $image->name, 'url' => TitleImage::urlOf($image->id, $image->sha256), 'animated' => $image->animated])->all(),
            'editable' => self::mayEdit($request),
            'maxImages' => TitleImage::MAX_IMAGES,
        ]);
    }

    /**
     * Ohne Konto nur Bilder, die eine Seite der Klassenlehrpersonen oder Eltern zeigt, mit Konto die Bilder aller Seiten. Ein Bild
     * ohne Seite sieht nur, wer Titelbilder ändern darf (Auflage 2330).
     */
    public function image(Request $request, TitleImage $image): HttpResponse
    {
        abort_unless(self::mayEdit($request) || TitlePictures::shows($image, $request->user() !== null), 404);

        return self::picture($request, TitleImage::version($image->sha256), $image->mime, $image->bytes());
    }

    public function update(Request $request): RedirectResponse
    {
        $data = $request->validate([
            ...self::pageRules(),
            'motif' => ['nullable', 'prohibits:image_id', Rule::in(TitlePictures::motifs())],
            'image_id' => ['nullable', 'uuid'],
        ], ['motif' => 'Bitte ein Titelbild wählen.', 'image_id' => 'Bitte ein Titelbild wählen.', ...self::PAGE_MESSAGES]);
        $image = isset($data['image_id']) ? TitleImage::query()->whereKey($data['image_id'])->first() : null;
        if (isset($data['image_id']) && $image === null) {
            throw ValidationException::withMessages(['image_id' => 'Dieses Bild gibt es nicht mehr. Bitte die Seite neu laden.']);
        }
        TitlePictures::choose($data['pages'], $data['motif'] ?? null, $image);
        self::record('changed', ['pages' => $data['pages'], 'motif' => $data['motif'] ?? null, 'title_image_id' => $image?->id]);

        return back()->with('status', 'Titelbild gespeichert.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([...self::pageRules(), 'name' => ['required', 'string', 'max:80'], 'animated' => ['required', 'boolean']],
            ['name.required' => 'Bitte eine Bezeichnung eingeben.', 'name.max' => 'Höchstens 80 Zeichen.', ...self::PAGE_MESSAGES]);
        if (TitleImage::query()->count() >= TitleImage::MAX_IMAGES) {
            throw ValidationException::withMessages(['image' => 'Es sind bereits '.TitleImage::MAX_IMAGES.' eigene Bilder gespeichert. Bitte zuerst eines löschen.']);
        }
        self::storePicture($request, TitleImage::MAX_KILOBYTES, fn (string $upload) => DB::transaction(function () use ($data, $upload): void {
            $image = TitleImage::add($data['name'], $upload, (bool) $data['animated']);
            TitlePictures::choose($data['pages'], null, $image);
            self::record('image_added', ['pages' => $data['pages'], 'title_image_id' => $image->id]);
        }));

        return back()->with('status', 'Titelbild gespeichert.');
    }

    /** Bewegung der Jahreszeit über dem Bild ein- oder ausschalten, für alle Seiten mit diesem Bild. */
    public function animate(Request $request, TitleImage $image): RedirectResponse
    {
        $image->fill(['animated' => (bool) $request->validate(['animated' => ['required', 'boolean']])['animated']]);
        if ($image->isDirty()) {
            DB::transaction(function () use ($image): void {
                $image->save();
                self::record('image_changed', ['title_image_id' => $image->id, 'animated' => $image->animated]);
            });
        }

        return back()->with('status', $image->animated ? 'Bewegung eingeschaltet.' : 'Bewegung ausgeschaltet.');
    }

    public function destroy(TitleImage $image): RedirectResponse
    {
        DB::transaction(function () use ($image): void {
            $choices = TitlePictureChoice::query()->where('title_image_id', $image->id)->get();
            // einzeln statt nur über den Fremdschlüssel, damit auch die Historie den Wegfall der Wahl festhält
            $choices->each->delete();
            $image->delete();
            self::record('image_removed', ['title_image_id' => $image->id, 'pages' => $choices->pluck('page')->all()]);
        });

        return back()->with('status', 'Bild gelöscht. Die Seiten zeigen wieder ihre Vorgabe.');
    }

    private const PAGE_MESSAGES = ['pages' => 'Bitte eine Seite wählen.', 'pages.*' => 'Diese Seite hat kein Titelbild.'];

    /** @return array<string, list<mixed>> */
    private static function pageRules(): array
    {
        return ['pages' => ['required', 'array', 'list'], 'pages.*' => ['required', 'distinct', Rule::in(TitlePictures::pages())]];
    }

    private static function mayEdit(Request $request): bool
    {
        $user = $request->user();

        return $user instanceof User && AccountRights::has($user, 'administration.access') && AccountRights::has($user, 'settings.write');
    }

    /** @param array<string, mixed> $details */
    private static function record(string $change, array $details): void
    {
        SecurityLog::record('settings.updated', Organization::id(), ['keys' => ['title_pictures'], 'title_picture' => $change] + $details);
    }
}

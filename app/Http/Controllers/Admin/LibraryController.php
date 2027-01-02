<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Order;
use App\Models\Publication;
use App\Services\Chariow;
use App\Services\MediaUploader;
use App\Support\SiteCache;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use RuntimeException;

class LibraryController extends Controller
{
    private const MESSAGES = ['chariow_product.regex' => 'L’identifiant Chariow ressemble à prd_abc123 : ni espace, ni adresse web.', 'title.required' => 'Le titre est obligatoire.', 'cover_file.*' => 'La couverture doit être une image JPG, PNG ou WebP de 10 Mo au plus.', 'file.*' => 'Le fichier doit être un PDF, un EPUB ou un ZIP de 50 Mo au plus.'];

    public function index()
    {
        return view('admin.library', ['pubs' => Publication::with('cover')->orderByDesc('published_on')->get(), 'products' => app(Chariow::class)->products()]);
    }

    protected function rules(): array
    {
        return ['title' => 'required|string|max:150', 'subtitle' => 'nullable|string|max:200', 'type' => ['required', Rule::in(Publication::TYPES)],
            'pages' => 'nullable|integer|min:0|max:5000', 'price' => 'nullable|integer|min:0', 'color' => 'required|in:ink,red,stone',
            'description' => 'nullable|string|max:20000', 'published_on' => 'nullable|date', 'toc' => 'nullable|string|max:2000',
            'file' => 'nullable|file|max:51200|mimes:pdf,epub,zip',
            'delivery' => 'nullable|in:fichier,imprime,choix',
            'cover_file' => 'nullable|image|mimes:jpg,jpeg,png,webp|max:10240', 'remove_cover' => 'nullable|boolean', 'chariow_product' => ['nullable', 'string', 'max:120', 'regex:/^[A-Za-z0-9_-]+$/']];
    }

    public function store(Request $r)
    {
        $d = $r->validate($this->rules(), self::MESSAGES);
        $p = new Publication();
        $this->fill($p, $d, $r);
        $p->slug = $this->slug($d['title']);
        $p->save();
        SiteCache::flush();
        ActivityLog::record('a ajouté la publication « '.$p->title.' »');

        return back()->with('ok', 'Publication ajoutée.');
    }

    public function update(Request $r, Publication $publication)
    {
        if ($r->has('price_only')) {
            $d = $r->validate(['price' => 'required|integer|min:0']);
            $this->checkSale($publication->chariow_product, (int) $d['price']);
            $publication->update($d);
            SiteCache::flush();

            return back()->with('ok', 'Prix mis à jour.');
        }
        $d = $r->validate($this->rules(), self::MESSAGES);
        $this->fill($publication, $d, $r);
        $publication->save();
        SiteCache::flush();
        ActivityLog::record('a modifié la publication « '.$publication->title.' »');

        return back()->with('ok', 'Publication enregistrée.');
    }

    /** Le lecteur paie le prix de Chariow : il doit être le même que celui affiché. */
    protected function checkSale(?string $product, int $price): void
    {
        if (! filled($product) || $price <= 0 || ! Chariow::key()) {
            return;
        }
        try {
            if ($warn = app(Chariow::class)->checkProduct($product, $price)) {
                session()->flash('err', $warn);
            }
        } catch (RuntimeException $e) {
            throw ValidationException::withMessages(['chariow_product' => $e->getMessage()]);
        }
    }

    protected function fill(Publication $p, array $d, Request $r): void
    {
        $this->checkSale($d['chariow_product'] ?? null, (int) ($d['price'] ?? 0));
        $p->fill(collect($d)->except(['file', 'toc', 'cover_file', 'remove_cover', 'delivery'])->all());
        $p->delivery = $d['delivery'] ?? $p->delivery ?? 'fichier';
        $p->pages = $d['pages'] ?? 0; $p->price = $d['price'] ?? 0;
        $p->published_on = $d['published_on'] ?? now();
        $p->format = $r->hasFile('file') ? strtoupper($r->file('file')->getClientOriginalExtension()) : ($p->format ?: 'PDF');
        $p->toc = array_values(array_filter(array_map('trim', preg_split('/\R/', (string) ($d['toc'] ?? ''))))) ?: ($p->toc ?? []);
        if ($r->hasFile('cover_file')) {
            $p->cover_id = app(MediaUploader::class)->store($r->file('cover_file'), $r->user(), 'Couverture : '.$d['title'])->id;
        } elseif ($r->boolean('remove_cover')) {
            $p->cover_id = null; // l'image reste dans la médiathèque
        }
        if ($r->hasFile('file')) {
            $new = $r->file('file')->store('publications', 'local');
            if (! $new) { // l'ancien fichier n'est retiré qu'une fois le nouveau bien enregistré
                throw ValidationException::withMessages(['file' => 'Le fichier n’a pas pu être enregistré : l’espace du serveur est plein ou protégé.']);
            }
            if ($p->file_path) Storage::disk('local')->delete($p->file_path);
            $p->file_path = $new;
        }
    }

    public function destroy(Publication $publication)
    {
        if (Order::where('publication_id', $publication->id)->where('status', 'payée')->where('test', false)->where('provider', 'xpaye')->where('format', 'fichier')->exists()) {
            return back()->with('err', 'Cette publication a été vendue : la supprimer priverait ses acheteurs de leur fichier.');
        }
        if ($publication->file_path) Storage::disk('local')->delete($publication->file_path);
        $publication->delete();
        SiteCache::flush();
        ActivityLog::record('a supprimé la publication « '.$publication->title.' »');

        return back()->with('ok', 'Publication supprimée.');
    }

    protected function slug(string $t): string
    {
        $b = Str::slug($t) ?: 'publication'; $s = $b; $i = 2;
        while (Publication::where('slug', $s)->exists()) $s = $b.'-'.$i++;

        return $s;
    }
}

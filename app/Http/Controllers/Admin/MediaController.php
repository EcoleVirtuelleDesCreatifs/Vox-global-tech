<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\ActivityLog;
use App\Models\Article;
use App\Models\Media;
use App\Services\MediaUploader;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

class MediaController extends Controller
{
    public function index(Request $r)
    {
        $media = Media::when($r->query('q'), fn ($q, $s) => $q->where(fn ($w) => $w->where('name', 'like', "%$s%")->orWhere('alt', 'like', "%$s%")))
            ->when($r->query('type'), fn ($q, $t) => $q->where('type', $t))->latest()->paginate(48)->withQueryString();
        $sel = $r->query('m') ? Media::find($r->query('m')) : null;

        return view('admin.media', ['media' => $media, 'sel' => $sel, 'total' => Media::sum('size'), 'count' => Media::count(),
            'usedBy' => $sel ? Article::where('cover_id', $sel->id)->get(['id', 'title']) : collect()]);
    }

    public function store(Request $r, MediaUploader $up)
    {
        $r->validate(['files' => 'required|array|max:20', 'files.*' => 'file|max:10240|mimes:jpg,jpeg,png,webp,gif,avif,pdf'],
            ['files.*.mimes' => 'Formats acceptés : images (jpg, png, webp, gif, avif) et PDF.', 'files.*.max' => '10 Mo maximum par fichier.']);
        $added = array_map(fn ($f) => $up->store($f, $r->user()), array_values($r->file('files')));
        $n = count($added);
        ActivityLog::record('a ajouté '.$n.' fichier(s) à la médiathèque');

        if ($r->expectsJson()) { // image insérée depuis l'éditeur d'article
            return response()->json(['files' => array_map(fn ($m) => ['id' => $m->id, 'url' => $m->url(), 'name' => $m->name], $added)]);
        }

        return back()->with('ok', $n.' fichier(s) ajouté(s).');
    }

    public function update(Request $r, Media $media)
    {
        $media->update($r->validate(['alt' => 'nullable|string|max:250', 'credit' => 'nullable|string|max:250',
            'source_url' => ['nullable', 'url:http,https', 'max:500'], 'license' => 'nullable|string|max:250', 'caption' => 'nullable|string|max:500']));
        \App\Support\SiteCache::flush();

        return back()->with('ok', 'Informations de l’image enregistrées.');
    }

    public function destroy(Media $media)
    {
        if ($media->path) Storage::disk('public')->delete($media->path);
        foreach ($media->variants ?? [] as $path) Storage::disk('public')->delete($path);
        \App\Support\SiteCache::flush();
        Article::where('cover_id', $media->id)->update(['cover_id' => null]);
        $media->delete();
        ActivityLog::record('a supprimé le fichier '.$media->name);

        return redirect()->route('admin.media')->with('ok', 'Fichier supprimé.');
    }
}

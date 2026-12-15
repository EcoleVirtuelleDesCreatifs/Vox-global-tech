@extends('errors.minimal')
@section('code', '500')
@section('title', 'Erreur du serveur')
@section('message', 'Un incident technique est survenu. Il est enregistré dans le journal du site.')
@php
    // Cause affichée aux seuls administrateurs connectés, sans les données envoyées ni les requêtes SQL
    $cause = null;
    try {
        if (auth()->hasUser() && auth()->user()->canDo('settings') && $e = $exception->getPrevious()) {
            $root = $e instanceof \Illuminate\Database\QueryException ? ($e->getPrevious() ?? $e) : $e;
            $cause = [class_basename($e), \Illuminate\Support\Str::limit($root->getMessage(), 400), str_replace(base_path().'/', '', $e->getFile()).':'.$e->getLine(),
                preg_match('/42S02|42S22|no such (table|column)/i', $root->getMessage()) ? 'La base n’est pas à jour : relancez la ligne de déploiement (php artisan migrate --force).' : null];
        }
    } catch (\Throwable) {
    }
@endphp
@if ($cause)
@section('cause')
<div class="cause"><b>Cause (visible par les administrateurs)</b><br>{{ $cause[0] }} : {{ $cause[1] }}<br>{{ $cause[2] }}@if ($cause[3])<br><b>{{ $cause[3] }}</b>@endif</div>
@endsection
@endif

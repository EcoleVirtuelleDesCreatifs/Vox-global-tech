@php
$table = (string) Illuminate\Mail\Markdown::parse($slot);
// Tableau « libellé / valeur » : l'en-tête Markdown vide est retiré
if (preg_match('~<thead>(.*?)</thead>~s', $table, $head) && trim(strip_tags($head[1])) === '') {
    $table = str_replace([$head[0], '<table>'], ['', '<table class="kv">'], $table);
}
@endphp
<div class="table">
{!! $table !!}
</div>

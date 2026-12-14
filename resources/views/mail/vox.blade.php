<x-mail::message :preheader="html_entity_decode(strip_tags(\Illuminate\Support\Str::markdown($lines[0] ?? $heading)), ENT_QUOTES)">
# {{ $heading }}

@foreach ($lines as $line)
{!! $line !!}

@endforeach
@if ($table)
<x-mail::table>
| | |
|:--|:--|
@foreach ($table as $row)
| {{ str_replace(['|', "\n"], ['/', ' '], (string) $row[0]) }} | {{ str_replace(['|', "\n"], ['/', ' '], (string) $row[1]) }} |
@endforeach
</x-mail::table>

@endif
@if ($button)
<x-mail::button :url="$button['url']" color="primary">
{{ $button['label'] }}
</x-mail::button>
@endif
@foreach ($outro as $line)
{!! $line !!}

@endforeach
La rédaction de {{ setting('name') }}
@if ($button)
<x-slot:subcopy>
Si le bouton « {{ $button['label'] }} » ne fonctionne pas, copiez ce lien dans votre navigateur : [{{ $button['url'] }}]({{ $button['url'] }})
</x-slot:subcopy>
@endif
</x-mail::message>

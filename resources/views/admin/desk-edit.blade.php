<details class="dk-edit"><summary>Modifier le sujet</summary>
  <form method="POST" action="{{ route('admin.desk.update', $t) }}">@csrf @method('PUT')
    <label class="form-label" for="te-t{{ $t->id }}">Titre en français</label><input id="te-t{{ $t->id }}" name="title" class="form-control" required maxlength="190" value="{{ $t->title }}">
    <label class="form-label mt-2" for="te-a{{ $t->id }}">Angle et consignes pour la rédaction</label><textarea id="te-a{{ $t->id }}" name="angle" rows="3" class="form-control" maxlength="1000" placeholder="Ce que l’article doit expliquer, ce qu’il faut éviter…">{{ $t->angle }}</textarea>
    <label class="form-label mt-2" for="te-r{{ $t->id }}">Rubrique</label><select id="te-r{{ $t->id }}" name="rubrique_id" class="form-select"><option value="">À choisir</option>@foreach ($rubriques as $r)<option value="{{ $r->id }}" @selected($t->rubrique_id === $r->id)>{{ $r->name }}</option>@endforeach</select>
    <p class="d-flex gap-2 flex-wrap mt-3 mb-0"><button class="btn btn-ink btn-sm" type="submit">Enregistrer</button><button class="btn btn-red btn-sm" type="submit" name="then" value="rediger">Enregistrer et rédiger</button></p></form></details>

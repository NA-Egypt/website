<ul class="uf-list access-people">
    @foreach ($people->sortBy(fn ($person) => $person->display_name ?: $person->name) as $person)
        <li><a href="{{ route('users.edit', $person) }}">{{ $person->display_name ?: $person->name }}</a></li>
    @endforeach
</ul>

{{--
    A repeatable group of fields, e.g. an event's programme, as a table.
    Themes can show it their own way with $entry->field('<key>') (the rows),
    or $field->rows($value) for each row's values ready to show.
--}}
<table class="entry-group entry-group-{{ $field->key }}">
    <thead>
        <tr>
            @foreach ($field->subfields as $sub)
                <th scope="col">{{ $sub->label }}</th>
            @endforeach
        </tr>
    </thead>
    <tbody>
        @foreach ($rows as $row)
            <tr>
                @foreach ($row as $cell)
                    <td>{{ $cell['display'] }}</td>
                @endforeach
            </tr>
        @endforeach
    </tbody>
</table>

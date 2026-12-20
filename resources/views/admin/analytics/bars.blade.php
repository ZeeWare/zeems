{{-- A ranked list with a thin bar per row. $rows: [['name' => …, 'value' => …, 'url' => …?]] --}}
@php($max = max([1, ...array_column($rows, 'value')]))
@if ($rows)
    <ol class="bars">
        @foreach ($rows as $row)
            <li>
                <div class="bars-row">
                    <span class="bars-name">
                        @if (! empty($row['url']))<a href="{{ $row['url'] }}">{{ $row['name'] }}</a>@else{{ $row['name'] }}@endif
                        @if (! empty($row['note']))<span class="muted small">{{ $row['note'] }}</span>@endif
                    </span>
                    <span class="bars-value">{{ \App\Analytics\Format::number($row['value']) }}</span>
                </div>
                <span class="bars-bar" style="width: {{ round($row['value'] / $max * 100, 1) }}%"></span>
            </li>
        @endforeach
    </ol>
@else
    <p class="muted">{{ $empty ?? __('admin.analytics.no_data') }}</p>
@endif

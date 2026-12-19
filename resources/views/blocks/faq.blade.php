<div class="zeems-faq">
    @foreach ($items as $item)
        <details>
            <summary>{{ $item['question'] }}</summary>
            <div class="zeems-faq-answer">{!! $item['html'] !!}</div>
        </details>
    @endforeach
</div>

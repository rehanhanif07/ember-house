@if ($tags)
    <span style="display: flex; gap: 4px; flex-wrap: wrap;">
        @foreach ($tags as $tag)
            <span class="cu-tag" data-tag="{{ $tag }}">{{ $tag }}</span>
        @endforeach
    </span>
@endif

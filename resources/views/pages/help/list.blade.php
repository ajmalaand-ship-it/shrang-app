<ul class="help-list">
    @foreach($items as $item)
        <li><a href="{{ $item->publicUrl() }}" lang="{{ $item->locale }}">{{ $item->title }}</a></li>
    @endforeach
</ul>

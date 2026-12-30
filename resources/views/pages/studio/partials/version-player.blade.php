@php($playerId = 'version-'.$recording->id)
<audio id="{{ $playerId }}" data-version-audio data-duration="{{ (int)$recording->duration_seconds }}"
       preload="metadata" src="{{ $recording->delivery_url }}"></audio>
@include('pages.studio.partials.media-controls', ['mediaId'=>$playerId,'studioIcons'=>true,'isReel'=>false])

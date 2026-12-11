@php
    $global ??= \App\Support\BlogDisplay::settings()['global'] ?? [];
    $visible = fn (string $field) => $post->type !== 'post' || \App\Support\BlogDisplay::visible($post, $field,
        isset($block['metadata'][$field]) && $block['metadata'][$field] !== 'inherit'
            ? [$field => $block['metadata'][$field] === 'show'] + $global : $global);
    $positionX = \App\Support\PublicImage::position($post->image_position_x);
    $positionY = \App\Support\PublicImage::position($post->image_position_y);
    $position = match($block['position'] ?? 'inherit') {
        'center' => 'center', 'top' => 'top', 'bottom' => 'bottom', default => "$positionX% $positionY%",
    };
@endphp
<article class="story-card" @if($slide ?? false) data-post-slide @endif @if($block['reveal'] ?? true) data-reveal @endif>
    <a href="{{ url($post->slug) }}/" class="story-card-link">
        @if($visible('image'))
            <div class="story-card-media" style="--photo-position: {{ $position }}">
                <img src="{{ $post->image ?: \App\Support\SiteBranding::image('social_image') }}" alt="" loading="lazy" decoding="async">
            </div>
        @endif
        <div class="story-card-content">
            <div class="story-card-meta">
                @if($post->category && $visible('category'))<span>{{ $post->category }}</span>@endif
                @if($post->published_at && $visible('published'))
                    <time datetime="{{ $post->published_at->toDateString() }}">{{ $post->published_at->format('j F Y') }}</time>
                @endif
                @if($post->updated_at && $post->type === 'post' && $visible('updated'))
                    <time datetime="{{ $post->updated_at->toDateString() }}">Updated {{ $post->updated_at->format('j F Y') }}</time>
                @endif
                @if($post->type === 'post') @include('site.partials.optional-post-meta') @endif
                @if($post->type === 'post' && $post->tags && $visible('tags') && (($block['metadata']['tags'] ?? null) === 'show' || ($post->display_options['tags'] ?? null) === 'show' || ($global['tags'] ?? false)))<span>{{ implode(', ', $post->tags) }}</span>@endif
            </div>
            <h3>{{ $post->title }}</h3>
            @if($post->summary && $visible('excerpt'))
                <p>{{ \Illuminate\Support\Str::limit($post->summary, $block['excerpt_length'] ?? 140) }}</p>
            @endif
            @if($visible('more'))<span class="story-card-arrow" aria-hidden="true">{{ ($block['more_text'] ?? '') ?: 'Read story' }} <span>→</span></span>@endif
        </div>
    </a>
</article>

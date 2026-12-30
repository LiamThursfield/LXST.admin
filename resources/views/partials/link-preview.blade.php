{{-- What chat apps and social sites show when a page is shared. Rendered here, not with Inertia's <Head>, as they don't run JavaScript --}}
<meta property="og:type" content="website">
<meta property="og:title" content="{{ $title }}">
@isset($description)
    <meta property="og:description" content="{{ $description }}">
@endisset
<meta property="og:image" content="{{ asset('share-image.png') }}">
<meta property="og:image:type" content="image/png">
<meta property="og:image:width" content="1200">
<meta property="og:image:height" content="630">
<meta name="twitter:card" content="summary_large_image">

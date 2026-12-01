<title>{{ $preview['title'] }}</title>
<meta name="description" content="{{ $preview['description'] }}">
@if (!empty($noindex))
<meta name="robots" content="noindex">
@endif
<link rel="canonical" href="{{ $preview['url'] }}">
<meta property="og:type" content="website">
<meta property="og:site_name" content="Kostaa">
<meta property="og:locale" content="bg_BG">
<meta property="og:title" content="{{ $preview['title'] }}">
<meta property="og:description" content="{{ $preview['description'] }}">
<meta property="og:url" content="{{ $preview['url'] }}">
<meta property="og:image" content="{{ $preview['image'] }}">
<meta property="og:image:type" content="{{ $preview['image_type'] }}">
<meta property="og:image:alt" content="{{ $preview['title'] }}">
<meta name="twitter:card" content="summary_large_image">
<meta name="twitter:title" content="{{ $preview['title'] }}">
<meta name="twitter:description" content="{{ $preview['description'] }}">
<meta name="twitter:image" content="{{ $preview['image'] }}">

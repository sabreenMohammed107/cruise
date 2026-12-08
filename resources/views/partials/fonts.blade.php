{{-- Web fonts, loaded without holding up the first paint: the page draws at once in the system font and switches
     when the fonts arrive (display=swap). Was an @import at the top of theme.css, which the browser only found after
     downloading theme.css, and which blocked the page until Google answered. preconnect opens the two Google
     connections while the HTML is still arriving. --}}
@php($fontsUrl = 'https://fonts.googleapis.com/css2?family=Manrope:wght@400;500;600;700;800&family=Sora:wght@500;600;700&family=IBM+Plex+Sans+Arabic:wght@400;500;600;700&display=swap')
<link rel="preconnect" href="https://fonts.googleapis.com">
<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
<link rel="preload" as="style" href="{{ $fontsUrl }}">
<link rel="stylesheet" href="{{ $fontsUrl }}" media="print" onload="this.media='all'">
<noscript><link rel="stylesheet" href="{{ $fontsUrl }}"></noscript>

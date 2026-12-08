<?php echo '<?xml version="1.0" encoding="UTF-8"?>'; ?>
<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">
    @foreach($entries as $entry)
    <url>
        <loc>{{ $entry['address'] }}</loc>
        @isset($entry['modified'])
        <lastmod>{{ $entry['modified'] }}</lastmod>
        @endisset
        @isset($entry['frequency'])
        <changefreq>{{ $entry['frequency'] }}</changefreq>
        @endisset
        @isset($entry['priority'])
        <priority>{{ $entry['priority'] }}</priority>
        @endisset
    </url>
    @endforeach
</urlset>

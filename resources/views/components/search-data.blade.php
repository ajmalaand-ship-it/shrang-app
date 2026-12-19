@php
    $base = route('home');
    $publisher = ['@id' => $base.'#organization'];
    $graph = [
        $publisher + ['@type' => 'Organization', 'name' => 'Shrang', 'url' => $base,
            'logo' => asset('favicons/android-chrome-512x512.png'), 'email' => 'support@shrang.com',
            'address' => \App\Services\Reminders::postalAddress()],
        ['@type' => 'WebSite', '@id' => $base.'#website', 'name' => 'Shrang', 'url' => $base,
            'publisher' => $publisher, 'potentialAction' => ['@type' => 'SearchAction',
                'target' => \App\Services\InterfaceLinks::route('discover').'?q={search_term_string}',
                'query-input' => 'required name=search_term_string']],
        ['@type' => 'SoftwareApplication', '@id' => $base.'#app', 'name' => 'Shrang',
            'url' => $base, 'publisher' => $publisher, 'applicationCategory' => 'MultimediaApplication',
            'operatingSystem' => 'Web', 'description' => __('questions.0.1'),
            'offers' => ['@type' => 'Offer', 'price' => 0, 'priceCurrency' => 'USD',
                'url' => \App\Services\InterfaceLinks::route('pricing'), 'description' => __('questions.2.1')]],
    ];
    if (isset($questions)) {
        $graph[] = ['@type' => 'FAQPage', 'mainEntity' => array_map(fn ($item) => [
            '@type' => 'Question', 'name' => $item[0], 'acceptedAnswer' => ['@type' => 'Answer', 'text' => $item[1]],
        ], $questions)];
    }
    $searchData = ['@context' => 'https://schema.org', '@graph' => $graph];
@endphp
<script type="application/ld+json">{!! \Illuminate\Support\Js::encode($searchData) !!}</script>

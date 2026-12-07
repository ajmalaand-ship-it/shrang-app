<?php

return [
    // To enable a language, add its ui.php, pages.php and seo.php, then add its entry here.
    // Disabled entries preserve the existing public language links.
    'locales' => [
        'en' => ['enabled' => true, 'label' => 'english', 'short' => 'en'],
        'ps' => ['enabled' => true, 'label' => 'pashto', 'account' => 'pashto_bilingual', 'rtl' => true],
        'fa' => ['enabled' => true, 'label' => 'dari', 'account' => 'dari_bilingual', 'rtl' => true],
        'ur' => ['enabled' => false, 'label' => 'urdu'],
        'ar' => ['enabled' => false, 'label' => 'arabic'],
        'hi' => ['enabled' => false, 'label' => 'hindi'],
    ],
];

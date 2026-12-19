<?php

$brand = config('interface.locales.ko.brand');

return [
    'titles' => [
        'studio_title' => ':title | Studio',
        'create_title' => '노래 만들기',
    ],
    'home' => [
        'meta_title' => "내 시로 한국어 노래 만들기 | {$brand}",
        'meta_description' => "시나 가사에 목소리와 반주를 더해 노래를 만들어 보세요. 스타일과 목소리를 고르고 노래, 커버, 릴을 다운로드하세요.",
    ],
    'descriptions' => [
        'create' => '가사를 직접 쓰거나 Shrang에 맡겨 노래를 만들어 보세요.',
        'progress_show' => '노래, 커버 이미지, 릴스가 만들어지는 진행 상황을 확인해요.',
        'studio_show' => '노래를 재생하고 다운로드하거나 커버 이미지와 릴스를 만들어요.',
        'dashboard' => '내 노래와 릴스를 찾아 Studio에서 열어요.',
        'discover' => '제목이나 가사로 검색하고 최신 한국어 노래를 들으며 가사를 읽어 보세요.',
        'player_show' => 'Shrang에서 듣기: :title',
        'pricing' => '노래, 커버, 릴에 필요한 크레딧을 확인하고 나에게 맞는 팩을 선택하세요.',
        'help_index' => 'Shrang에서 노래를 만들고 다운로드하고 관리하는 방법을 알아봐요.',
        'help_topic' => 'Shrang 도움말 주제: :topic',
        'help_article' => 'Shrang 도움말에서 답 찾기: :title',
        'about' => 'Shrang에서 내 시를 노래로 만들고 커버와 릴을 함께 공유하는 방법을 알아보세요.',
        'support' => '로그인, 크레딧 구매, 노래 다운로드에 대한 도움을 받거나 Shrang 팀에 문의하세요.',
        'terms' => '내 노래에 대한 권리와 Shrang 이용 및 크레딧 구매 조건을 확인하세요.',
        'privacy' => 'Shrang이 저장하는 정보와 내 노래를 볼 수 있는 사람, 개인정보 관리 방법을 알아보세요.',
        'login' => 'Shrang에 로그인해서 노래를 만들고 관리해요.',
        'register' => 'Shrang 계정을 만들고 첫 노래를 시작해 보세요.',
    ],
    'auth_labels' => [
        'forgot_password' => '비밀번호 찾기',
        'confirm_google_login' => 'Shrang 계정 확인',
        'reset_password' => '비밀번호 재설정',
        'login' => '로그인',
        'verify_email' => '이메일 주소 인증 | Shrang',
        'register' => '계정 만들기',
    ],
    'dashboard_text_labels' => [
        'title' => '내 클립',
    ],
    'account_text_labels' => [
        'title' => '내 계정',
    ],
    'discover_text_labels' => [
        'title' => '둘러보기 | Shrang',
    ],
    'privacy_labels' => [
        'title' => '개인정보처리방침 | Shrang',
    ],
    'pricing_labels' => [
        'title' => '요금 | Shrang',
    ],
    'terms_labels' => [
        'title' => '이용약관 | Shrang',
    ],
    'faq_labels' => [
        'title' => '자주 묻는 질문 | Shrang',
    ],
    'support_labels' => [
        'title' => '지원 | Shrang',
    ],
    'error_titles' => [
        'not_found' => '페이지를 찾을 수 없어요',
        'server_error' => '서버 오류',
        'service_unavailable' => '서비스를 이용할 수 없어요',
    ],
    'title_formats' => [
        'title_shrang' => ':title | Shrang',
        'title_shrang_2' => ':title | Shrang',
    ],
];

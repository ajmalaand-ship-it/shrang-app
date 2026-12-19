<?php

$brand = config('interface.locales.ja.brand');

return [
    'titles' => [
        'studio_title' => ':title｜Studio',
        'create_title' => '曲を作る',
    ],
    'home' => [
        'meta_title' => "自分の詩から日本語の曲を作る | {$brand}",
        'meta_description' => "詩や歌詞に歌声と伴奏をつけて曲にしましょう。曲調と声を選び、曲、カバー、リールをダウンロードできます。",
    ],
    'descriptions' => [
        'create' => '自分で歌詞を書くか、Shrangに書いてもらい、曲にできます。',
        'progress_show' => '曲、カバー画像、リールの作成状況を確認できます。',
        'studio_show' => '曲を聴いたりダウンロードしたり、カバー画像やリールを作ったりできます。',
        'dashboard' => '作った曲やリールを探し、Studioで開けます。',
        'discover' => 'タイトルや歌詞から曲を検索。最新の日本語の曲を歌詞を読みながら楽しめます。',
        'player_show' => 'Shrangで「:title」を聴く。',
        'pricing' => '曲、カバー、リールに必要なクレジット数を確認し、自分に合ったパックを選べます。',
        'help_index' => 'Shrangで曲を作る、ダウンロードする、管理する方法を確認できます。',
        'help_topic' => 'Shrangの「:topic」に関するヘルプ記事です。',
        'help_article' => 'Shrangのヘルプ記事「:title」で解決方法を確認できます。',
        'about' => 'Shrangで詩を曲に仕上げ、カバーやリールと一緒に共有する方法を紹介します。',
        'support' => 'ログイン、クレジットの購入、曲のダウンロードについて調べたり、Shrangに問い合わせたりできます。',
        'terms' => '作成した曲に関する権利と、Shrangの利用やクレジットの購入に関する規約を確認できます。',
        'privacy' => 'Shrangが保存するデータ、曲の公開範囲、個人情報の管理方法を確認できます。',
        'login' => 'Shrangにログインして、曲を作ったり管理したりできます。',
        'register' => 'Shrangに新規登録して、曲作りを始めましょう。',
    ],
    'auth_labels' => [
        'forgot_password' => 'パスワードを忘れた場合',
        'confirm_google_login' => 'Shrangアカウントを確認',
        'reset_password' => 'パスワードを再設定',
        'login' => 'ログイン',
        'verify_email' => 'メールアドレスを確認｜Shrang',
        'register' => 'アカウントを作成',
    ],
    'dashboard_text_labels' => [
        'title' => 'マイクリップ',
    ],
    'account_text_labels' => [
        'title' => 'マイアカウント',
    ],
    'discover_text_labels' => [
        'title' => 'みんなの曲｜Shrang',
    ],
    'privacy_labels' => [
        'title' => 'プライバシーポリシー｜Shrang',
    ],
    'pricing_labels' => [
        'title' => '料金｜Shrang',
    ],
    'terms_labels' => [
        'title' => '利用規約｜Shrang',
    ],
    'faq_labels' => [
        'title' => 'よくある質問｜Shrang',
    ],
    'support_labels' => [
        'title' => 'サポート｜Shrang',
    ],
    'error_titles' => [
        'not_found' => 'ページが見つかりません',
        'server_error' => 'サーバーエラー',
        'service_unavailable' => 'サービスを利用できません',
    ],
    'title_formats' => [
        'title_shrang' => ':title｜Shrang',
        'title_shrang_2' => ':title｜Shrang',
    ],
];

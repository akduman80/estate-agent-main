<?php

/*
 * SEO ve Yapay Zekâ Görünürlük Merkezi.
 * SEO_CENTER_ENABLED=false yapılırsa yönetim modülü ve /llms.txt kapanır; sitenin geri kalanı etkilenmez.
 * Bu dosya EİDS, OTP, WhatsApp, R2 veya üyelik ayarlarına dokunmaz.
 */
return [
    'enabled' => (bool) env('SEO_CENTER_ENABLED', true),

    // Arama ve kullanıcı adına sayfa açan yapay zekâ botları (eğitim botları değildir).
    'search_bots' => [
        'Googlebot' => 'Google Arama',
        'Bingbot' => 'Microsoft Bing ve Copilot',
        'OAI-SearchBot' => 'ChatGPT arama sonuçları',
        'ChatGPT-User' => 'ChatGPT kullanıcı isteğiyle sayfa açma',
        'PerplexityBot' => 'Perplexity arama',
        'Claude-SearchBot' => 'Claude arama',
        'Claude-User' => 'Claude kullanıcı isteğiyle sayfa açma',
        'YandexBot' => 'Yandex',
    ],

    // Yapay zekâ eğitim botları: izin durumu yalnızca gösterilir, kendiliğinden değiştirilmez.
    'training_bots' => [
        'GPTBot' => 'OpenAI model eğitimi',
        'ClaudeBot' => 'Anthropic model eğitimi',
        'Google-Extended' => 'Google Gemini eğitimi',
        'CCBot' => 'Common Crawl',
    ],
];

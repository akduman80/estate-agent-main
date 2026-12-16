<?php

/*
 * SEO ve Yapay Zekâ Görünürlük Merkezi.
 * SEO_CENTER_ENABLED=false yapılırsa yönetim modülü ve /llms.txt kapanır; sitenin geri kalanı etkilenmez.
 * Bu dosya EİDS, OTP, WhatsApp, R2 veya üyelik ayarlarına dokunmaz.
 */
return [
    'enabled' => (bool) env('SEO_CENTER_ENABLED', true),

    // Hakkımızda ve SSS sayfalarındaki firma bilgileri (İlhan Akduman'ın verdiği bilgiler, 16.12.2026).
    'company' => [
        'legal_owner' => 'İlhan Akduman',
        'license_number' => '8000022',
        'opening_hours' => '08:00 - 17:00',
        'whatsapp' => '0530 360 77 69',
        'social' => [
            'Instagram' => 'https://www.instagram.com/zydemlak/',
            'Facebook' => 'https://www.facebook.com/zydemlak',
            'YouTube' => 'https://www.youtube.com/channel/UCpvN-IHD43qyHgh6ADiJjUA',
            'X' => 'https://x.com/zydemlak',
        ],
    ],

    // Hakkımızda ve SSS metinlerinin son güncelleme tarihi; yayına alındığı gün güncellenir.
    'content_updated' => env('SEO_CONTENT_UPDATED', '2026-12-16'),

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

<?php

/*
 * Otomatik haber: sunucu Salı ve Cuma 10:00'da (Türkiye saati) Gemini + Google Arama ile
 * güncel kaynaklara dayanan bir haber/rehber yazar, kapak görselini çizer ve yayınlar.
 * Panelden kapatmak için Setting: auto_news_enabled = false.
 * Yayın yerine onaya düşürmek için Setting: auto_news_status = in_review.
 */
return [
    'enabled' => env('AUTO_NEWS_ENABLED', true),
    'model' => env('AUTO_NEWS_MODEL', env('GEMINI_MODEL', 'gemini-3.5-flash-lite')),
    'max_output_tokens' => (int) env('AUTO_NEWS_MAX_OUTPUT_TOKENS', 8000),
    'timeout' => (int) env('AUTO_NEWS_TIMEOUT', 150),
    'category' => env('AUTO_NEWS_CATEGORY', 'GÜNDEM EKONOMİ'),
    'author_email' => env('AUTO_NEWS_AUTHOR_EMAIL', 'info@zydemlak.com'),

    // Sırayla dönen konular. Her konu güncel bilgi için Google Arama ile araştırılır.
    'topics' => [
        ['topic' => 'Türkiye konut piyasasında son gelişmeler: TÜİK konut satış istatistikleri, konut kredisi faizleri ve fiyat eğilimleri; Osmaniye için ne anlama geliyor', 'tag' => 'Piyasa gündemi', 'icon' => 'chart'],
        ['topic' => 'Güncel kira artış oranı (TÜFE 12 aylık ortalama), kiracı ve ev sahibinin hakları, kira sözleşmesinde dikkat edilecekler', 'tag' => 'Kira rehberi', 'icon' => 'key'],
        ['topic' => 'Osmaniye\'de arsa ve tarla alırken imar durumu, hisseli tapu, yol ve parsel sorgulama konusunda dikkat edilmesi gerekenler', 'tag' => 'Arsa rehberi', 'icon' => 'house'],
        ['topic' => 'Tapu işlemlerinde güncel düzenlemeler, harç ve döner sermaye, Güvenli Ödeme Sistemi ve e-Devlet tapu hizmetleri', 'tag' => 'Tapu rehberi', 'icon' => 'doc'],
        ['topic' => 'Konut kredisi kullanırken bilinmesi gerekenler: güncel faiz ortamı, kredi oranları, peşinat ve masraflar', 'tag' => 'Finansman', 'icon' => 'calc'],
        ['topic' => 'Emlak ilanı mevzuatı ve EİDS ile ilgili güncel duyurular; sahte ilan ve kapora dolandırıcılığından korunma', 'tag' => 'Güvenli emlak', 'icon' => 'shield'],
        ['topic' => 'Kentsel dönüşüm, riskli yapı tespiti, deprem güvenliği ve zorunlu deprem sigortası (DASK) hakkında güncel bilgiler', 'tag' => 'Deprem ve konut', 'icon' => 'house'],
        ['topic' => 'Gayrimenkul satışında değer artışı kazancı vergisi, emlak vergisi ve beyan dönemleri hakkında güncel bilgiler', 'tag' => 'Vergi rehberi', 'icon' => 'calc'],
        ['topic' => 'Kat karşılığı inşaat sözleşmesi yaparken arsa sahibinin dikkat etmesi gerekenler', 'tag' => 'İnşaat rehberi', 'icon' => 'doc'],
        ['topic' => 'İkinci el ev alırken kontrol listesi: tapu, iskan, aidat, yapı denetimi, ekspertiz', 'tag' => 'Ev alma rehberi', 'icon' => 'house'],
    ],
];

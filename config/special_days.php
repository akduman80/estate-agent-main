<?php

/*
 * Özel gün videoları. Tarihler Diyanet İşleri Başkanlığı 2027 dinî günler takviminden alınmıştır.
 * Her yıl sonunda bir sonraki yılın dinî günleri eklenmelidir (panelde uyarı çıkar).
 * type: cuma | ramazan_bayrami | kurban_bayrami | kandil | ramazan | resmi
 * time: Türkiye saati. Aynı gün aynı kayıt bir kez paylaşılır.
 */
return [
    'friday_time' => '18:00', // Perşembe 18:00 (Cuma bir gün önceden)

    'religious' => [
        ['date' => '2027-01-04', 'type' => 'kandil', 'name' => 'Miraç Kandili', 'time' => '17:00'],
        ['date' => '2027-01-22', 'type' => 'kandil', 'name' => 'Berat Kandili', 'time' => '17:00'],
        ['date' => '2027-02-08', 'type' => 'ramazan', 'name' => 'Ramazan', 'time' => '08:00'],
        ['date' => '2027-03-05', 'type' => 'kandil', 'name' => 'Kadir Gecesi', 'time' => '17:00'],
        ['date' => '2027-03-09', 'type' => 'ramazan_bayrami', 'name' => 'Ramazan Bayramı', 'time' => '08:00'],
        ['date' => '2027-05-16', 'type' => 'kurban_bayrami', 'name' => 'Kurban Bayramı', 'time' => '08:00'],
        ['date' => '2027-08-13', 'type' => 'kandil', 'name' => 'Mevlid Kandili', 'time' => '17:00'],
        ['date' => '2027-12-02', 'type' => 'kandil', 'name' => 'Regaip Kandili', 'time' => '17:00'],
        ['date' => '2027-12-24', 'type' => 'kandil', 'name' => 'Miraç Kandili', 'time' => '17:00'],
    ],

    // Her yıl aynı gün (ay-gün).
    'national' => [
        ['md' => '04-23', 'name' => '23 Nisan Ulusal Egemenlik ve Çocuk Bayramı', 'time' => '12:00'],
        ['md' => '05-19', 'name' => '19 Mayıs Atatürk\'ü Anma, Gençlik ve Spor Bayramı', 'time' => '12:00'],
        ['md' => '08-30', 'name' => '30 Ağustos Zafer Bayramı', 'time' => '12:00'],
        ['md' => '10-29', 'name' => '29 Ekim Cumhuriyet Bayramı', 'time' => '12:00'],
    ],

    // Önceden yazılmış, kontrol edilmiş mesajlar. Hadis/ayet içermez.
    'messages' => [
        'cuma' => [
            'Cumanız mübarek, dualarınız kabul olsun.',
            'Bu mübarek günde gönlünüze huzur, evinize bereket dileriz.',
            'Sağlık, huzur ve bereketle dolu bir cuma dileriz.',
            'Cumanın bereketi evinize, işinize ve sofranıza dolsun.',
            'Rabbim dualarımızı kabul, gönüllerimizi huzurla doldursun.',
            'Sevdiklerinizle birlikte huzurlu ve bereketli bir cuma dileriz.',
            'Bu güzel günde dualarınız kabul olsun, yuvanız huzurla dolsun.',
            'Cumanız hayırlara vesile olsun; sağlıkla, huzurla kalın.',
        ],
        'kandil' => [
            'Bu mübarek gecenin evinize huzur, gönlünüze ferahlık getirmesini dileriz.',
            'Dualarınızın kabul olduğu, huzurla dolu bir gece dileriz.',
        ],
        'ramazan' => ['On bir ayın sultanı Ramazan\'a hoş geldin. Oruçlarınız ve dualarınız kabul olsun.'],
        'ramazan_bayrami' => ['Sevdiklerinizle birlikte sağlık, huzur ve mutluluk dolu bir bayram dileriz.'],
        'kurban_bayrami' => ['Kurbanlarınız ve dualarınız kabul olsun; sevdiklerinizle huzurlu bir bayram dileriz.'],
        'resmi' => ['Nice bayramlara; bayramınız kutlu olsun.'],
    ],
];

<?php

return [
    // Uyarılar (Türkiye saati). Bitiş anındaki kaldırma günün her saatinde yapılır.
    'warn_from' => '09:00',
    'warn_until' => '20:00',
    // WhatsApp: 09:00 ve 19:00 Durum paylaşımlarıyla çakışmayan, 09:00-20:00 içindeki pencere.
    'whatsapp_from' => '09:30',
    'whatsapp_until' => '18:30',
    'whatsapp_gap_seconds' => 120,
    'list_days' => 14,
];

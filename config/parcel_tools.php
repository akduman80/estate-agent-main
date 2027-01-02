<?php

return [
    /*
     * TKGM Parsel Sorgu 21 Aralık 2026'da e-Devlet girişine geçti; otomatik ada/parsel, sınır,
     * sokak ve kapı numarası sorgusu kapalıdır. Yalnızca İZİNLİ bir veri sağlayıcısı
     * ProjectParcelLookupController ve ProjectMapAddresses içine bağlandıktan sonra true yapın.
     */
    'provider_enabled' => (bool) env('PARCEL_PROVIDER_ENABLED', false),
];
